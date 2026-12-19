<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Tests\Input;

use PHPUnit\Framework\TestCase;
use Survos\TuiExtrasBundle\Event\TableRowChangeEvent;
use Survos\TuiExtrasBundle\Event\TableRowEvent;
use Survos\TuiExtrasBundle\Input\MouseInput;
use Survos\TuiExtrasBundle\Model\TreeNode;
use Survos\TuiExtrasBundle\Model\TuiColumn;
use Survos\TuiExtrasBundle\Source\ArrayTableSource;
use Survos\TuiExtrasBundle\Widget\DataTableWidget;
use Survos\TuiExtrasBundle\Widget\DetailPanelWidget;
use Survos\TuiExtrasBundle\Widget\TreeWidget;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Style\Direction;
use Symfony\Component\Tui\Style\Style;
use Symfony\Component\Tui\Terminal\VirtualTerminal;
use Symfony\Component\Tui\Tui;
use Symfony\Component\Tui\Widget\ContainerWidget;
use Symfony\Component\Tui\Widget\KeyBindingWidget;

final class WidgetRegressionTest extends TestCase
{
    private function table(): DataTableWidget
    {
        return new DataTableWidget(new ArrayTableSource([
            ['name' => 'alpha'], ['name' => 'bébé'], ['name' => 'café noir'], ['name' => 'delta'], ['name' => 'echo'],
        ], [new TuiColumn('name', 'Name', sortable: true)]));
    }

    private function tree(): TreeWidget
    {
        return (new TreeWidget())->setRoots([TreeNode::leaf('a', 'a'), TreeNode::leaf('b', 'b')]);
    }

    public function testEventsUseDestinationPageEvenBeforeRepaint(): void
    {
        $table = $this->table();
        $context = new RenderContext(60, 5);
        $table->render($context);
        $changes = $selected = [];
        $table->onRowChange(static function (TableRowChangeEvent $event) use (&$changes): void {
            $changes[] = $event->row['name'];
        });
        $table->onSelect(static function (TableRowEvent $event) use (&$selected): void {
            $selected[] = $event->row['name'];
        });
        foreach (['k', 'j', 'j', "\r", 'k', "\033[6~", "\033[6~", 'j', "\033[5~"] as $key) {
            $table->handleInput($key);
        }
        self::assertSame(['bébé', 'café noir', 'bébé', 'café noir', 'echo', 'café noir'], $changes);
        self::assertSame(['café noir'], $selected);
        $table->render(new RenderContext(60, 4));
        self::assertSame('café noir', $table->getSelectedRow()['name']);
        $table->render(new RenderContext(60, 12));
        self::assertSame('café noir', $table->getSelectedRow()['name']);
        $table->handleInput('s');
        $table->handleInput('s');
        self::assertSame('echo', $table->getSelectedRow()['name']);
    }

    public function testInputInterception(): void
    {
        $table = $this->table();
        $tree = $this->tree();
        foreach ([$table, $tree] as $widget) {
            $widget->render(new RenderContext(40, 8));
            $widget->onInput(static fn (string $key) => 'j' === $key);
            $widget->handleInput('j');
        }
        self::assertSame('a', $tree->getCursorNode()->data);
        self::assertSame('alpha', $table->getSelectedRow()['name']);
        $tree->handleInput("\033[B");
        self::assertSame('b', $tree->getCursorNode()->data);
        $table->handleInput('/');
        $table->handleInput('j');
        self::assertSame('alpha', $table->getSelectedRow()['name']);
    }

    public function testNativeSearchEditingPasteAndCancel(): void
    {
        $table = $this->table();
        $context = new RenderContext(48, 9);
        $table->render($context);
        foreach (['/', 'é'] as $key) {
            $table->handleInput($key);
        }
        self::assertSame('bébé', $table->getSelectedRow()['name']);
        foreach (["\x7f", "\033[200~café\033[201~", ' ', 'n', 'o', 'r', "\033[D", 'i', "\r"] as $key) {
            $table->handleInput($key);
        }
        self::assertSame('café noir', $table->getSelectedRow()['name']);
        $table->handleInput('/');
        $table->handleInput('x');
        self::assertNull($table->getSelectedRow());
        self::assertStringContainsString('No results', implode('', $table->render($context)));
        $table->handleInput("\033");
        self::assertSame('café noir', $table->getSelectedRow()['name']);
        $table->handleInput("\033");
        self::assertSame('alpha', $table->getSelectedRow()['name']);
    }

    public function testWideGraphemesAndStylesSurviveWrapping(): void
    {
        $panel = new DetailPanelWidget();
        foreach (['界界ABC', "a界界e\u{301}X", "\033[31m界界ABC\033[0m"] as $value) {
            $lines = $panel->setContent($value)->render(new RenderContext(5, 4));
            $plain = static fn (string $text) => preg_replace('/\x1b\[[0-9;]*m/', '', $text);
            self::assertSame($plain($value), $plain(implode('', array_map('ltrim', $lines))));
            foreach ($lines as $line) {
                self::assertLessThanOrEqual(5, AnsiUtils::visibleWidth($line));
            }
        }
        self::assertCount(2, $panel->render(new RenderContext(1, 2)));
    }

    public function testPointerTargetsRenderedPaneAndLeavesFocusAlone(): void
    {
        $tui = new Tui(terminal: $terminal = new VirtualTerminal(80, 12));
        $split = (new ContainerWidget())->setStyle(new Style(direction: Direction::Horizontal, gap: 1));
        $split->add($left = $this->tree())->add($right = $this->tree());
        $tui->add($split)->add(new KeyBindingWidget())->setFocus($left);
        (new MouseInput())->attach($tui);
        $tui->start();
        try {
            $tui->processRender();
            self::assertStringContainsString('Expand', $terminal->getOutput());
            $tui->handleInput("\033[<65;60;1M");
            $tui->handleInput("\033[<65;1;12M");
            self::assertSame('a', $left->getCursorNode()->data);
            self::assertSame('b', $right->getCursorNode()->data);
            $tui->handleInput("\033[<0;60;1M");
            self::assertSame('a', $right->getCursorNode()->data);
            self::assertSame($left, $tui->getFocus());
        } finally {
            $tui->stop();
        }
    }

    public function testClickMovesTableCursorWithoutActivating(): void
    {
        $tui = new Tui(terminal: new VirtualTerminal(80, 14));
        $table = $this->table();
        $table->onSelect(static function (): void {
            self::fail('A row click must not activate the selection.');
        });
        $tui->add(new KeyBindingWidget())->add($table)->setFocus($table);
        (new MouseInput())->attach($tui);
        $tui->start();
        try {
            $tui->processRender();
            $rect = $tui->getWidgetRect($table);
            self::assertGreaterThan(0, $rect->row);
            // Terminal coordinates start at one. Skip the header and separator.
            $tui->handleInput(sprintf("\033[<0;4;%dM", $rect->row + 4));
            self::assertSame('bébé', $table->getSelectedRow()['name']);
            $tui->handleInput(sprintf("\033[<0;4;%dM", $rect->row + 1));
            self::assertSame('bébé', $table->getSelectedRow()['name']);
        } finally {
            $tui->stop();
        }
    }

    public function testHelpTracksSearchModeAndMarkdownCanReattach(): void
    {
        $tui = new Tui(terminal: $terminal = new VirtualTerminal(90, 18));
        $panel = (new DetailPanelWidget())->setMarkdown('# Hello');
        $tui->add($panel)->remove($panel)->add($panel);
        $panel->setContent('Plain')->setMarkdown('Again');
        $tui->remove($panel);
        $tui->add($table = $this->table())->add(new KeyBindingWidget())->setFocus($table);
        $tui->start();
        try {
            $tui->processRender();
            self::assertStringContainsString('Search', $terminal->consumeOutput());
            $tui->handleInput('/');
            $tui->processRender();
            self::assertStringContainsString('Apply', $terminal->consumeOutput());
            self::assertCount(1, $tui->getFocusManager()->all());
        } finally {
            $tui->stop();
        }
    }
}
