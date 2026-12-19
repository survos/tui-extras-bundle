<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Input;

use Survos\TuiExtrasBundle\Contract\MouseAwareInterface;
use Survos\TuiExtrasBundle\Enum\MouseAction;
use Survos\TuiExtrasBundle\Enum\MouseButton;
use Survos\TuiExtrasBundle\Event\MouseEvent;
use Symfony\Component\Tui\Event\InputEvent;
use Symfony\Component\Tui\Tui;
use WachterJohannes\TuiMouse\ClickTracker;
use WachterJohannes\TuiMouse\MouseButton as ReportButton;
use WachterJohannes\TuiMouse\MouseEvent as Report;
use WachterJohannes\TuiMouse\MouseEventKind;
use WachterJohannes\TuiMouse\MouseTracking;

final class MouseInput
{
    private bool $attached = false;

    public function __construct(
        private readonly MouseParser $parser = new MouseParser(),
    ) {
    }

    public function attach(Tui $tui): void
    {
        if ($this->attached || !class_exists(ClickTracker::class)) {
            return;
        }
        $this->attached = true;

        $clicks = new ClickTracker();
        $lastHit = null;
        $tui->addListener(function (InputEvent $input) use ($tui, $clicks, &$lastHit): void {
            $data = $input->getData();
            if (!str_starts_with($data, "\033[<") && !str_starts_with($data, "\033[M")) {
                return;
            }
            // Never let an invalid or unsupported mouse report reach a text editor.
            $input->stopPropagation();
            $widgets = $tui->getFocusManager()->all();
            $target = $tui->getFocus() ?? ($widgets[0] ?? null);
            if (null === $target) {
                return;
            }

            $mouse = $this->parser->parse($data, $target);
            if (null === $mouse) {
                return;
            }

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
            if ($lastHit !== $hit || $mouse->isWheel() || MouseAction::Drag === $mouse->action) {
                $clicks->reset();
            }
            $lastHit = $hit;
            if (null !== $hit) {
                $count = 0;
                if (MouseAction::Press === $mouse->action && MouseButton::Left === $mouse->button) {
                    $count = $clicks->track(new Report(MouseEventKind::Press, ReportButton::Left, $mouse->column, $mouse->row));
                }
                $local = $tui->getWidgetRect($hit)?->toRelative($mouse->row, $mouse->column);
                $mouse = new MouseEvent($hit, $mouse->column, $mouse->row, $mouse->button, $mouse->action,
                    $mouse->shift, $mouse->alt, $mouse->ctrl, $local['col'] ?? null, $local['row'] ?? null, $count);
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
        // A linked development checkout can precede the host's Composer update.
        if (!class_exists(MouseTracking::class)) {
            $tui->run();

            return;
        }
        $this->attach($tui);
        $tracking = new MouseTracking($tui->getTerminal(), alternateScreen: $fullScreen, drag: true);
        try {
            $tracking->enable();
            $tui->run();
        } finally {
            $tracking->disable();
        }
    }
}
