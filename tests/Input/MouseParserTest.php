<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Tests\Input;

use PHPUnit\Framework\TestCase;
use Survos\TuiExtrasBundle\Enum\MouseAction;
use Survos\TuiExtrasBundle\Enum\MouseButton;
use Survos\TuiExtrasBundle\Input\MouseParser;
use Symfony\Component\Tui\Widget\TextWidget;

final class MouseParserTest extends TestCase
{
    private MouseParser $parser;
    private TextWidget $target;

    protected function setUp(): void
    {
        $this->parser = new MouseParser();
        $this->target = new TextWidget('target');
    }

    public function testParsesSgrWheelCoordinatesAsZeroBased(): void
    {
        $event = $this->parser->parse("\x1b[<64;12;7M", $this->target);

        self::assertNotNull($event);
        self::assertSame(MouseButton::WheelUp, $event->button);
        self::assertSame(MouseAction::Wheel, $event->action);
        self::assertSame(11, $event->column);
        self::assertSame(6, $event->row);
        self::assertSame($this->target, $event->getTarget());
    }

    public function testParsesSgrWheelDownWithModifiers(): void
    {
        $event = $this->parser->parse("\x1b[<93;1;1M", $this->target);

        self::assertNotNull($event);
        self::assertSame(MouseButton::WheelDown, $event->button);
        self::assertTrue($event->shift);
        self::assertTrue($event->alt);
        self::assertTrue($event->ctrl);
    }

    public function testParsesSgrRelease(): void
    {
        $event = $this->parser->parse("\x1b[<0;4;5m", $this->target);

        self::assertNotNull($event);
        self::assertSame(MouseButton::Left, $event->button);
        self::assertSame(MouseAction::Release, $event->action);
    }

    public function testParsesLegacyX10Wheel(): void
    {
        $event = $this->parser->parse("\x1b[M".\chr(96).\chr(38).\chr(40), $this->target);

        self::assertNotNull($event);
        self::assertSame(MouseButton::WheelUp, $event->button);
        self::assertSame(5, $event->column);
        self::assertSame(7, $event->row);
    }

    public function testHorizontalWheelPreservesDirectionAndModifiers(): void
    {
        foreach ([66 => MouseButton::WheelLeft, 67 => MouseButton::WheelRight] as $code => $button) {
            $modified = $code | 4 | 8 | 16;
            foreach (["\033[<{$modified};4;5M", "\033[M".chr(32 + $modified).chr(36).chr(37)] as $data) {
                $event = $this->parser->parse($data, $this->target);
                self::assertSame($button, $event?->button);
                self::assertTrue($event->isWheel());
                self::assertSame([3, 4, true, true, true], [$event->column, $event->row, $event->shift, $event->alt, $event->ctrl]);
            }
        }
    }

    public function testInvalidCoordinatesAndUnsupportedButtonsCannotBecomeClicks(): void
    {
        foreach (["\033[<0;0;1M", "\033[<0;1;0M", "\033[<0;100000;1M", "\033[M   ", "\033[<64;1;1m", "\033[<128;1;1M", "\033[<256;1;1M", "\033[<0;1;1M\n"] as $data) {
            self::assertNull($this->parser->parse($data, $this->target));
        }
    }

    public function testMotionAndLegacyRelease(): void
    {
        self::assertSame(MouseAction::Drag, $this->parser->parse("\033[<32;2;2M", $this->target)?->action);
        self::assertSame(MouseAction::Move, $this->parser->parse("\033[<35;2;2M", $this->target)?->action);
        self::assertSame(MouseAction::Release, $this->parser->parse("\033[M#!!", $this->target)?->action);
    }

    public function testIgnoresKeyboardInput(): void
    {
        self::assertNull($this->parser->parse('j', $this->target));
    }
}
