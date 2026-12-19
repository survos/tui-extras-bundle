<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Command;

use Survos\A2ui\Form;
use Survos\TuiExtrasBundle\Browser\BrowserPrompt;
use Survos\TuiExtrasBundle\Input\MouseInput;
use Survos\TuiExtrasBundle\Widget\A2uiFormWidget;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Tui;

#[AsCommand('browse:a2ui', 'Try a local A2UI coffee order form', aliases: ['a2ui'])]
final class BrowseA2uiCommand
{
    public function __invoke(
        OutputInterface $output,
        #[Option('Print the initial form without starting a terminal session')] bool $preview = false,
        #[Option('Wait for a local browser response')] bool $web = false,
        #[Option('Print the private URL without opening a browser')] bool $noOpen = false,
        #[Option('Read an A2UI JSON file or - for stdin')] ?string $surface = null,
    ): int {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        if (!class_exists(Form::class)) {
            $errors->writeln('<comment>The coffee demo needs the optional survos/a2ui library. Install it with composer require survos/a2ui.</comment>');

            return Command::FAILURE;
        }

        $demo = \dirname(__DIR__, 2).'/demo/a2ui';
        if (null !== $surface && '-' !== $surface && (!stream_is_local($surface) || !is_file($surface))) {
            $errors->writeln('Expected a local surface file or - for stdin.');

            return Command::INVALID;
        }
        $json = '-' === $surface ? stream_get_contents(\STDIN, 65537) : file_get_contents($surface ?? $demo.'/coffee.json', length: 65537);
        if ($web && !$preview) {
            $media = null === $surface ? ['drink' => [
                'espresso' => ['image' => $demo.'/espresso.svg'],
                'latte' => ['image' => $demo.'/latte.svg'],
            ]] : [];
            $action = BrowserPrompt::local()->ask($json, $media, open: !$noOpen);
            if (null !== $action) {
                $output->writeln(json_encode($action, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW);
            }

            return Command::SUCCESS;
        }

        $form = Form::parse($json);
        $tui = new Tui();
        $event = null;
        $widget = new A2uiFormWidget($form, static function (?array $action) use ($tui, &$event): void {
            $event = $action;
            $tui->stop();
        });
        if ($preview) {
            $output->writeln($widget->render(new RenderContext(80, 16)), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }
        if (!stream_isatty(\STDIN) || !stream_isatty(\STDOUT)) {
            $errors->writeln('Run in a terminal or use --preview.');

            return Command::INVALID;
        }

        $tui->add($widget)->setFocus($widget);
        (new MouseInput())->run($tui, fullScreen: true);
        if (null !== $event) {
            $output->writeln(json_encode($event, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT), OutputInterface::OUTPUT_RAW);
        }

        return Command::SUCCESS;
    }
}
