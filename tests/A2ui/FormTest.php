<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Tests\A2ui;

use PHPUnit\Framework\TestCase;
use Survos\A2ui\Form;
use Survos\TuiExtrasBundle\Command\BrowseA2uiCommand;
use Survos\TuiExtrasBundle\Input\MouseInput;
use Survos\TuiExtrasBundle\Widget\A2uiFormWidget;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Terminal\VirtualTerminal;
use Symfony\Component\Tui\Tui;

final class FormTest extends TestCase
{
    public function testCommandPreview(): void
    {
        $output = new BufferedOutput();
        self::assertSame(0, (new BrowseA2uiCommand())($output, preview: true));
        $text = $output->fetch();
        self::assertStringContainsString('Coffee break', $text);
        self::assertStringContainsString('Name on cup', $text);
        self::assertStringNotContainsString('previewOrder', $text);
    }

    public function testSubmitOnce(): void
    {
        $events = [];
        $widget = new A2uiFormWidget(Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json')), static function ($event) use (&$events): void {
            $events[] = $event;
        });
        $widget->setFocused(true);
        $context = new RenderContext(80, 15);
        self::assertStringContainsString('(*) Espresso', $widget->render($context)[3]);
        foreach (["\033[D", "\t", "\t", "\t", "\r"] as $key) {
            $widget->handleInput($key);
        }
        self::assertSame([], $events);
        self::assertContains('Required: Name on cup', $widget->render($context));
        foreach ($widget->render(new RenderContext(9, 2)) as $line) {
            self::assertLessThanOrEqual(9, AnsiUtils::visibleWidth($line));
        }
        foreach (["\033[200~", "\r", "\033[201~", "\033[200~A\033[201~", 'B', "\x7f", 'C', "\t", "\r", "\r"] as $key) {
            $widget->handleInput($key);
        }
        self::assertCount(1, $events);
        self::assertSame(['drink' => ['latte'], 'extras' => [], 'name' => 'AC'], (array) $events[0]['action']['context']);
    }

    public function testKeyboardExtras(): void
    {
        $events = [];
        $widget = new A2uiFormWidget(Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json')), static function ($event) use (&$events): void {
            $events[] = $event;
        });
        $context = new RenderContext(80, 16);
        $widget->render($context);
        foreach (["\t", ' ', "\033[B", ' ', ' ', "\033[B", ' ', "\033[B", ' '] as $key) {
            $widget->handleInput($key);
        }
        self::assertStringContainsString('[ ] Sugar', implode('', $widget->render($context)));
        self::assertSame([], $events);
        foreach (["\t", 'Sam', "\t", "\r"] as $key) {
            $widget->handleInput($key);
        }
        self::assertSame(['cream', 'whipped-cream', 'cinnamon'], $events[0]['action']['context']->extras);
    }

    public function testPointerUsesVisibleRowsAndIgnoresRelease(): void
    {
        $events = [];
        $widget = new A2uiFormWidget(Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json')), static function ($event) use (&$events): void {
            $events[] = $event;
        });
        $tui = new Tui(terminal: $terminal = new VirtualTerminal(80, 18));
        $tui->add($widget)->setFocus($widget);
        (new MouseInput())->attach($tui);
        $tui->start();
        try {
            $tui->processRender();
            foreach (["\033[<0;32;4M", "\033[<0;4;7M", "\033[<0;4;7m", "\033[<0;8;8M", "\033[<0;4;8M"] as $data) {
                $tui->handleInput($data);
                $tui->processRender();
            }
            $terminal->simulateResize(80, 6);
            $tui->processRender();
            // Whipped cream is now on the fifth visible row, Sugar on the fourth.
            $tui->handleInput("\033[<0;4;5M");
            $terminal->simulateResize(80, 18);
            $tui->processRender();
            $tui->handleInput("\033[<0;6;11M");
            $tui->handleInput('Sam');
            $tui->handleInput("\033[<0;40;13M");
            self::assertSame([], $events);
            $tui->handleInput("\033[<0;6;13M");
            self::assertCount(1, $events);
            self::assertSame(['drink' => ['latte'], 'extras' => ['sugar', 'whipped-cream'], 'name' => 'Sam'], (array) $events[0]['action']['context']);
        } finally {
            $tui->stop();
        }
    }

    public function testHorizontalWheelTargetsDrinkAndCannotSubmitOrToggleExtras(): void
    {
        $events = [];
        $widget = new A2uiFormWidget(Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json')), static function ($event) use (&$events): void {
            $events[] = $event;
        });
        $tui = new Tui(terminal: new VirtualTerminal(80, 18));
        $tui->add($widget)->setFocus($widget);
        (new MouseInput())->attach($tui);
        $tui->start();
        try {
            $tui->processRender();
            foreach (["\033[<0;4;6M", "\033[<67;4;4M", "\033[<66;4;7M", "\033[<67;6;13M", "\033[<0;6;11M", 'Sam', "\033[<128;6;13M"] as $data) {
                $tui->handleInput($data);
                $tui->processRender();
            }
            self::assertSame([], $events);
            $tui->handleInput("\033[<0;6;13M");
            self::assertCount(1, $events);
            self::assertSame(['drink' => ['latte'], 'extras' => ['cream'], 'name' => 'Sam'], (array) $events[0]['action']['context']);
        } finally {
            $tui->stop();
        }
    }

    public function testShiftTabFromButtonDoesNotWriteDiagnosticsIntoTheScreen(): void
    {
        $form = Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json'));
        $widget = new A2uiFormWidget($form, static fn () => self::fail('Navigation submitted the form.'));
        $context = new RenderContext(193, 45);
        $tui = new Tui(terminal: $terminal = new VirtualTerminal(193, 45));
        $tui->add($widget)->setFocus($widget);
        (new MouseInput())->attach($tui);
        $tui->start();
        // Even a deprecation printed outside the screen writer shifts subsequent redraws.
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $tui->processRender();
            foreach ([12 => '> [ Preview order ]', 9 => '> Name on cup', 5 => '> [ ] Cream', 3 => '> Drink'] as $row => $prefix) {
                $terminal->simulateInput("\033[Z");
                $tui->processRender();
                self::assertStringStartsWith($prefix, $widget->render($context)[$row]);
                if (12 === $row) {
                    $terminal->simulateInput("\033[200~ignored\033[201~");
                    $terminal->simulateInput('x');
                }
            }
            $terminal->simulateInput("\t");
            self::assertSame('> [ ] Cream', $widget->render($context)[5]);
        } finally {
            restore_error_handler();
            $tui->stop();
        }
    }

    public function testCancel(): void
    {
        $events = [];
        $widget = new A2uiFormWidget(Form::parse(file_get_contents(__DIR__.'/../../demo/a2ui/coffee.json')), static function ($event) use (&$events): void {
            $events[] = $event;
        });
        $widget->render(new RenderContext(60, 10));
        $widget->handleInput("\033");
        $widget->handleInput("\r");
        self::assertSame([null], $events);
    }
}
