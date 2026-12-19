<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Widget;

use Survos\TuiExtrasBundle\Highlighter\SyntaxHighlighter;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;
use Symfony\Component\Tui\Widget\MarkdownWidget;
use Symfony\Component\Tui\Widget\VerticallyExpandableInterface;
use Symfony\Component\Tui\Widget\WidgetContext;

/**
 * Read-only text/code/markdown pane with title and separator.
 *
 * Styled sub-elements:
 *   ::title     — top header line
 *   ::separator — line below title
 *   ::content   — body text lines (not applied to pre-colored ANSI content)
 *
 * For plain text or syntax-highlighted content:  setContent(string $text, string $title)
 * For Markdown files:                            setMarkdown(string $markdown, string $title)
 *
 * setMarkdown() delegates body rendering to MarkdownWidget (league/commonmark +
 * tempest/highlight) but keeps the bundle's title/separator chrome.
 */
class DetailPanelWidget extends AbstractWidget implements VerticallyExpandableInterface
{
    private bool $expanded = true;
    private string $content = '';
    private string $title = '';
    private bool $isMarkdown = false;
    private ?MarkdownWidget $markdownWidget = null;

    protected function onAttach(WidgetContext $context): void
    {
        if (null !== $this->markdownWidget) {
            $this->attachChild($this->markdownWidget);
        }
    }

    protected function onDetach(): void
    {
        if (null !== $this->markdownWidget) {
            $this->detachChild($this->markdownWidget);
        }
    }

    public function expandVertically(bool $expand): static
    {
        $this->expanded = $expand;

        return $this;
    }

    public function isVerticallyExpanded(): bool
    {
        return $this->expanded;
    }

    public function setContent(string $content, string $title = ''): static
    {
        if ($this->content !== $content || $this->title !== $title || $this->isMarkdown) {
            $this->content = $content;
            $this->title = $title;
            if (null !== $this->markdownWidget) {
                $this->detachChild($this->markdownWidget);
                $this->markdownWidget = null;
            }
            $this->isMarkdown = false;
            $this->invalidate();
        }

        return $this;
    }

    /**
     * Render body as formatted Markdown using MarkdownWidget (league/commonmark).
     * Requires league/commonmark and tempest/highlight — both required by this bundle.
     */
    public function setMarkdown(string $markdown, string $title = ''): static
    {
        $changed = $this->content !== $markdown || $this->title !== $title || !$this->isMarkdown;

        $this->content = $markdown;
        $this->title = $title;
        $this->isMarkdown = true;

        if (null === $this->markdownWidget) {
            $this->markdownWidget = new MarkdownWidget($markdown);
            if (null !== $this->getContext()) {
                $this->attachChild($this->markdownWidget);
            }
        } else {
            $this->markdownWidget->setText($markdown);
        }

        if ($changed) {
            $this->invalidate();
        }

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function render(RenderContext $context): array
    {
        $cols = $context->getColumns();
        $maxRows = $context->getRows();
        $lines = [];

        if ('' !== $this->title) {
            $lines[] = $this->applyElement('title', AnsiUtils::truncateToWidth(
                ' '.$this->title,
                $cols,
                '',
            ));
            $lines[] = $this->applyElement('separator', str_repeat('─', $cols));
        }

        $bodyRows = max(1, $maxRows - \count($lines));

        if ($this->isMarkdown && null !== $this->markdownWidget) {
            $bodyContext = $context->withRows($bodyRows);
            $bodyLines = SyntaxHighlighter::fixHeadings($this->markdownWidget->render($bodyContext));

            foreach ($bodyLines as $line) {
                if (\count($lines) >= $maxRows) {
                    break;
                }
                $lines[] = $line;
            }
        } else {
            foreach (explode("\n", $this->content) as $raw) {
                if (\count($lines) >= $maxRows) {
                    break;
                }
                foreach ($this->wrapLine($raw, $cols) as $line) {
                    $lines[] = $this->applyElement('content', $line);
                    if (\count($lines) >= $maxRows) {
                        break 2;
                    }
                }
            }
        }

        while (\count($lines) < $maxRows) {
            $lines[] = '';
        }

        return array_slice($lines, 0, $maxRows);
    }

    /** @return \Generator<string> */
    private function wrapLine(string $raw, int $columns): \Generator
    {
        $indent = $columns > 2 ? ' ' : '';
        $width = $columns - \strlen($indent);
        if ($width <= 0) {
            yield '';

            return;
        }

        if (AnsiUtils::visibleWidth($raw) <= $width) {
            yield $indent.$raw;

            return;
        }

        // Only cut at whole cell boundaries. sliceToWidth carries prior SGR codes forward.
        $start = $used = 0;
        $reset = str_contains($raw, "\033") ? "\033[0m" : '';
        foreach (AnsiUtils::walkCells($raw) as $cell) {
            if ($used && $used + $cell['width'] > $width) {
                yield $indent.AnsiUtils::sliceToWidth($raw, $start, min($used, $width)).$reset;
                $start += $used;
                $used = 0;
            }
            $used += $cell['width'];
        }
        if ($used) {
            yield $indent.AnsiUtils::sliceToWidth($raw, $start, min($used, $width)).$reset;
        }
    }
}
