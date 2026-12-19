<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Input;

use Survos\TuiExtrasBundle\Enum\MouseAction;
use Survos\TuiExtrasBundle\Enum\MouseButton;
use Survos\TuiExtrasBundle\Event\MouseEvent;
use Symfony\Component\Tui\Widget\AbstractWidget;
use WachterJohannes\TuiMouse\MouseButton as ReportButton;
use WachterJohannes\TuiMouse\MouseEventKind;
use WachterJohannes\TuiMouse\MouseParser as ReportParser;

final class MouseParser
{
    private const int MODIFIERS = 4 | 8 | 16;

    public function parse(string $data, AbstractWidget $target): ?MouseEvent
    {
        $report = ReportParser::parse($data);
        if (null === $report || str_ends_with($data, "\n")) {
            return null;
        }

        // Upstream groups horizontal wheels and extended buttons under Other.
        // Read only the original button byte, after the report has been validated.
        $code = 'M' === $data[2] ? \ord($data[3]) - 32 : (int) substr($data, 3);
        if ($code > 127) {
            return null;
        }
        $button = match ($report->kind) {
            MouseEventKind::WheelUp => MouseButton::WheelUp,
            MouseEventKind::WheelDown => MouseButton::WheelDown,
            default => match ($report->button) {
                ReportButton::Left => MouseButton::Left,
                ReportButton::Middle => MouseButton::Middle,
                ReportButton::Right => MouseButton::Right,
                ReportButton::None => MouseButton::None,
                ReportButton::Other => match ($code & ~self::MODIFIERS) {
                    66 => MouseButton::WheelLeft,
                    67 => MouseButton::WheelRight,
                    default => null,
                },
            },
        };
        if (null === $button) {
            return null;
        }

        $action = match ($button) {
            MouseButton::WheelUp, MouseButton::WheelDown, MouseButton::WheelLeft, MouseButton::WheelRight => MouseAction::Wheel,
            default => match ($report->kind) {
                MouseEventKind::Press => MouseAction::Press,
                MouseEventKind::Release => MouseAction::Release,
                MouseEventKind::Move => MouseAction::Move,
                MouseEventKind::Drag => MouseAction::Drag,
            },
        };

        return new MouseEvent($target, $report->x, $report->y, $button, $action, $report->shift, $report->alt, $report->ctrl);
    }
}
