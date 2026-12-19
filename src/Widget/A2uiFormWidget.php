<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Widget;

use Survos\A2ui\Form;
use Survos\TuiExtrasBundle\Contract\MouseAwareInterface;
use Survos\TuiExtrasBundle\Enum\MouseAction;
use Survos\TuiExtrasBundle\Enum\MouseButton;
use Survos\TuiExtrasBundle\Event\MouseEvent;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\BracketedPasteTrait;
use Symfony\Component\Tui\Widget\FocusableInterface;
use Symfony\Component\Tui\Widget\FocusableTrait;
use Symfony\Component\Tui\Widget\InputWidget;
use Symfony\Component\Tui\Widget\KeybindingsTrait;
use Symfony\Component\Tui\Widget\SelectListWidget;

final class A2uiFormWidget extends AbstractWidget implements FocusableInterface, MouseAwareInterface
{
    use BracketedPasteTrait;
    use FocusableTrait;
    use KeybindingsTrait;

    private int $index = 0;
    private array $model;
    /** @var array<string, InputWidget> */
    private array $editors = [];
    /** @var array<string, SelectListWidget> */
    private array $lists = [];
    /** @var array<int, list<array{int, int, int, ?string}>> Logical row to [start, end, field, option]. */
    private array $hits = [];
    private int $firstRow = 0;
    private int $visibleRows = 0;
    private string $error = '';
    private bool $done = false;

    /** @param \Closure(?array):void $finish Receives one action envelope or null on cancel. */
    public function __construct(private readonly Form $form, private readonly \Closure $finish)
    {
        $this->model = $form->initial;
        foreach ($form->fields as $path => $field) {
            if ($field['multiple']) {
                $items = [];
                foreach ($field['options'] as $value => $label) {
                    $items[] = ['value' => $value, 'label' => $label, 'checked' => in_array($value, $this->model[$path], true)];
                }
                $this->lists[$path] = new SelectListWidget($items, count($items), multiselect: true);
            } elseif (!$field['options']) {
                $this->editors[$path] = (new InputWidget())->setValue($this->model[$path]);
            }
        }
    }

    protected static function getDefaultKeybindings(): array
    {
        return [
            'leave_list' => ['tab', 'shift+tab'],
            'next' => ['tab', 'down'], 'previous' => ['shift+tab', 'up'],
            'back' => ['left'], 'forward' => ['right', 'space'],
            'activate' => ['enter'], 'cancel' => ['escape', 'ctrl+c'],
        ];
    }

    public function handleInput(string $data): void
    {
        if ($this->done || ($this->onInput && ($this->onInput)($data))) {
            return;
        }
        $this->invalidate();
        $this->error = '';
        $keys = $this->getKeybindings();
        $paths = array_keys($this->form->fields);
        $path = $paths[$this->index] ?? null;
        $count = count($paths) + 1;
        // Consume paste before navigation so embedded tabs and returns cannot activate a button.
        $paste = $this->processBracketedPaste($data);
        if (null !== $paste) {
            if (null !== $path && isset($this->editors[$path])) {
                if (!Form::safe($paste) || strlen($this->model[$path].$paste) > 512) {
                    $this->error = 'Use printable text up to 512 bytes.';
                } else {
                    $editor = $this->editors[$path];
                    $editor->handleInput("\033[200~".$paste."\033[201~");
                    $this->model[$path] = $editor->getValue();
                }
            }

            return;
        }
        if ('' === $data || $this->isBufferingPaste()) {
            return;
        }
        $enter = $keys->matches($data, 'activate') || "\n" === $data;
        if ($keys->matches($data, 'cancel')) {
            $this->done = true;
            ($this->finish)(null);
        } elseif ($enter && null === $path) {
            if (null !== $invalid = $this->form->firstInvalid($this->model)) {
                $this->index = array_search($invalid, $paths, true);
                $this->error = 'Required: '.$this->form->fields[$invalid]['label'];

                return;
            }
            $this->done = true;
            ($this->finish)($this->form->action($this->model));
        } elseif (null !== $path && isset($this->lists[$path]) && !$enter && !$keys->matches($data, 'leave_list')) {
            $this->updateList($path, $data);
        } elseif ($enter || $keys->matches($data, 'next')) {
            $this->index = ($this->index + 1) % $count;
        } elseif ($keys->matches($data, 'previous')) {
            $this->index = ($this->index + $count - 1) % $count;
        } elseif (null !== $path && isset($this->editors[$path])) {
            $editor = $this->editors[$path];
            $editor->handleInput($data);
            if (Form::safe($editor->getValue())) {
                $this->model[$path] = $editor->getValue();
            } else {
                $editor->setValue($this->model[$path]);
                $this->error = 'Use printable text up to 512 bytes.';
            }
        } elseif (null !== $path && ($keys->matches($data, 'back') || $keys->matches($data, 'forward'))) {
            $values = array_keys($this->form->fields[$path]['options']);
            $position = array_search($this->model[$path][0] ?? null, $values, true);
            $step = $keys->matches($data, 'back') ? -1 : 1;
            $position = false === $position ? min(0, $step) : $position + $step;
            $this->model[$path] = [$values[($position + count($values)) % count($values)]];
        }
    }

    private function updateList(string $path, string $data): void
    {
        $list = $this->lists[$path];
        $list->handleInput($data);
        $this->model[$path] = array_column($list->getSelectedItems(), 'value');
    }

    public function handleMouse(MouseEvent $event): void
    {
        if ($this->done || $this->isBufferingPaste()) {
            return;
        }
        $row = $event->widgetRow ?? $event->row;
        if ($row < 0 || $row >= $this->visibleRows) {
            return;
        }
        if ($event->isWheel()) {
            if (MouseButton::WheelLeft === $event->button || MouseButton::WheelRight === $event->button) {
                $index = $this->hits[$row + $this->firstRow][0][2] ?? null;
                $field = null === $index ? null : array_values($this->form->fields)[$index] ?? null;
                if ($field && $field['options'] && !$field['multiple']) {
                    $this->index = $index;
                    $this->handleInput(MouseButton::WheelLeft === $event->button ? "\033[D" : "\033[C");
                }

                return;
            }
            if (MouseButton::WheelUp === $event->button || MouseButton::WheelDown === $event->button) {
                $this->handleInput(MouseButton::WheelUp === $event->button ? "\033[A" : "\033[B");
            }

            return;
        }
        $col = $event->widgetColumn ?? $event->column;
        if (MouseAction::Press !== $event->action || MouseButton::Left !== $event->button) {
            return;
        }
        foreach ($this->hits[$row + $this->firstRow] ?? [] as [$start, $end, $index, $value]) {
            if ($col < $start || $col >= $end) {
                continue;
            }
            $this->index = $index;
            $this->error = '';
            $this->invalidate();
            $path = array_keys($this->form->fields)[$index] ?? null;
            if (null === $path) {
                $this->handleInput("\r");
            } elseif (isset($this->lists[$path])) {
                $position = array_search($value, array_keys($this->form->fields[$path]['options']), true);
                $this->lists[$path]->setSelectedIndex($position);
                $this->updateList($path, ' ');
            } elseif (null !== $value) {
                $this->model[$path] = [$value];
            }

            return;
        }
    }

    public function render(RenderContext $context): array
    {
        $this->hits = [];
        $width = $context->getColumns();
        $height = $context->getRows();
        if ($width < 1 || $height < 1) {
            return [];
        }
        $lines = [...$this->form->lines, ''];
        $index = 0;
        foreach ($this->form->fields as $path => $field) {
            $active = $index === $this->index;
            $prefix = $active ? '> ' : '  ';
            $row = count($lines);
            if ($active) {
                $focus = $row;
            }
            if ($field['multiple']) {
                $lines[] = '  '.$field['label'];
                $cursor = $this->lists[$path]->getSelectedItem()['value'];
                foreach ($field['options'] as $key => $label) {
                    $current = $active && $cursor === $key;
                    if ($current) {
                        $focus = count($lines);
                    }
                    $line = ($current ? '> ' : '  ').(in_array($key, $this->model[$path], true) ? '[x] ' : '[ ] ').$label;
                    $this->hits[count($lines)][] = [0, AnsiUtils::visibleWidth($line), $index, $key];
                    $lines[] = $line;
                }
            } elseif ($field['options']) {
                $line = $prefix.$field['label'];
                foreach ($field['options'] as $key => $label) {
                    $start = AnsiUtils::visibleWidth($line) + 3;
                    $line .= '   '.($this->model[$path] === [$key] ? '(*) ' : '( ) ').$label;
                    $this->hits[$row][] = [$start, AnsiUtils::visibleWidth($line), $index, $key];
                }
                if (AnsiUtils::visibleWidth($line) > $width) {
                    $selected = $this->model[$path][0] ?? null;
                    $line = $prefix.($field['options'][$selected] ?? 'Choose').' / '.$field['label'];
                    $values = array_keys($field['options']);
                    $next = null === $selected ? 0 : (array_search($selected, $values, true) + 1) % count($values);
                    $this->hits[$row] = [[0, $width, $index, $values[$next]]];
                }
                $lines[] = $line;
            } else {
                $this->hits[$row] = $this->hits[$row + 1] = [[0, $width, $index, null]];
                $lines[] = $prefix.$field['label'];
                $lines[] = $this->editors[$path]->setPrompt('  ')->setFocused($active && $this->isFocused())->render($context)[0];
                if ($active) {
                    ++$focus;
                }
            }
            ++$index;
        }
        $lines[] = '';
        $focus ??= count($lines);
        $button = ($index === $this->index ? '> ' : '  ').'[ '.$this->form->caption.' ]';
        $this->hits[count($lines)][] = [2, AnsiUtils::visibleWidth($button), $index, null];
        $lines[] = $button;
        $footer = $this->error ?: ($this->lists
            ? 'Tab / Shift-Tab: move   Arrows: choose   Space: toggle   Enter: OK   Esc: exit'
            : 'Tab or Up/Down: move   Left/Right: choose   Enter: next or submit   Esc: cancel');
        $rows = max(1, $height - 1);
        $this->firstRow = max(0, $focus - $rows + 1);
        $lines = array_slice($lines, $this->firstRow, $rows);
        $this->visibleRows = count($lines);
        if ($height > 1) {
            $lines[] = $footer;
        }

        return array_map(static fn (string $line) => AnsiUtils::truncateToWidth($line, $width, ''), $lines);
    }
}
