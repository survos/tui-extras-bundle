<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Input;

use Survos\TuiExtrasBundle\Contract\MouseAwareInterface;
use Survos\TuiExtrasBundle\Event\MouseEvent;
use Symfony\Component\Tui\Event\InputEvent;
use Symfony\Component\Tui\Tui;

final class MouseInput
{
    private const ENABLE = "\x1b[?1000h\x1b[?1002h\x1b[?1006h";
    private const DISABLE = "\x1b[?1006l\x1b[?1002l\x1b[?1000l";

    private bool $attached = false;

    public function __construct(
        private readonly MouseParser $parser = new MouseParser(),
    ) {
    }

    public function attach(Tui $tui): void
    {
        if ($this->attached) {
            return;
        }
        $this->attached = true;

        $tui->addListener(function (InputEvent $input) use ($tui): void {
            $widgets = $tui->getFocusManager()->all();
            $target = $tui->getFocus() ?? ($widgets[0] ?? null);
            if (null === $target) {
                return;
            }

            $mouse = $this->parser->parse($input->getData(), $target);
            if (null === $mouse) {
                return;
            }

            $input->stopPropagation();
            // Keep global listeners (including tab handlers) working over non-interactive chrome.
            $hit = null;
            foreach ($widgets as $candidate) {
                if ($candidate instanceof MouseAwareInterface
                    && $tui->getWidgetRect($candidate)?->contains($mouse->row, $mouse->column)) {
                    $hit = $candidate;
                    break;
                }
            }
            // Before the first draw there are no rectangles. Preserve direct input in headless use.
            if (null === $hit && !$tui->isRunning() && $target instanceof MouseAwareInterface && null === $tui->getWidgetRect($target)) {
                $hit = $target;
            }
            if (null !== $hit) {
                $local = $tui->getWidgetRect($hit)?->toRelative($mouse->row, $mouse->column);
                $mouse = new MouseEvent($hit, $mouse->column, $mouse->row, $mouse->button, $mouse->action,
                    $mouse->shift, $mouse->alt, $mouse->ctrl, $local['col'] ?? null, $local['row'] ?? null);
            }
            $tui->getEventDispatcher()->dispatch($mouse);

            if (!$mouse->isPropagationStopped() && null !== $hit) {
                $hit->handleMouse($mouse);
                $tui->requestRender();
            }
        }, priority: 100);
    }

    public function run(Tui $tui, bool $fullScreen = false): void
    {
        $this->attach($tui);
        // Pointer reports are screen-relative. Anchor the layout at the origin for hit testing.
        $tui->getTerminal()->write(($fullScreen ? "\033[?1049h\033[H" : '').self::ENABLE);

        try {
            $tui->run();
        } finally {
            $tui->getTerminal()->write(self::DISABLE.($fullScreen ? "\033[?1049l" : ''));
        }
    }
}
