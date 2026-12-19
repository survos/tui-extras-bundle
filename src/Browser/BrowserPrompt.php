<?php

declare(strict_types=1);

namespace Survos\TuiExtrasBundle\Browser;

use Survos\A2ui\Form;

/** One local question per server. Only the host may supply files, never the incoming surface. */
final class BrowserPrompt
{
    public function __construct(private readonly string $stimulus)
    {
        if (!is_file($stimulus)) {
            throw new \RuntimeException('Provide the local @hotwired/stimulus ES module via A2UI_STIMULUS.');
        }
    }

    public static function local(): self
    {
        $relative = '/assets/vendor/@hotwired/stimulus/stimulus.index.js';

        return new self(getenv('A2UI_STIMULUS') ?: (is_file(getcwd().$relative)
            ? getcwd().$relative : dirname(__DIR__, 4).$relative));
    }

    /**
     * @param array<string,array<string,array{image?:string,audio?:string,reference?:string}>> $media      Trusted files keyed by field and option
     * @param array<string,string>                                                             $references Trusted labels and local files or HTTPS links
     */
    public function ask(string $json, array $media = [], array $references = [], bool $open = true, int $timeout = 600): ?array
    {
        if ('cli' !== PHP_SAPI || $timeout < 1) {
            throw new \InvalidArgumentException('Use a CLI process with a positive timeout.');
        }
        $form = Form::parse($json);
        $files = [];
        $register = static function (string $path, string $kind) use (&$files): string {
            if ('reference' === $kind && str_starts_with($path, 'https://') && filter_var($path, FILTER_VALIDATE_URL)) {
                return $path;
            }
            $file = realpath($path);
            if (!$file || !is_file($file) || !is_readable($file) || filesize($file) > 25000000) {
                throw new \InvalidArgumentException('Missing or oversized review file.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
            // Only the two bundled illustrations may use active SVG content.
            $demo = dirname(__DIR__, 2).'/demo/a2ui/';
            $type = match ($mime) {
                'image/svg+xml' => in_array($file, [$demo.'espresso.svg', $demo.'latte.svg'], true) ? 'image' : null,
                'image/png', 'image/jpeg', 'image/webp', 'image/gif' => 'image',
                'audio/mpeg', 'audio/ogg', 'audio/x-wav', 'audio/wav', 'audio/mp4' => 'audio',
                default => null,
            };
            if (!$type || ($type !== $kind && 'reference' !== $kind)) {
                throw new \InvalidArgumentException('Unsupported preview format.');
            }
            $id = 'media-'.count($files);
            $files[$id] = [$file, $mime];

            return $id;
        };
        $previews = [];
        foreach ($media as $path => $options) {
            foreach ($options as $key => $assets) {
                if (!isset($form->fields[$path]['options'][$key])) {
                    throw new \InvalidArgumentException('Preview does not match an option.');
                }
                foreach ($assets as $kind => $file) {
                    $previews[$path][$key][$kind] = $register($file, $kind);
                }
            }
        }
        foreach ($references as $label => $file) {
            $references[$label] = $register($file, 'reference');
        }

        $dir = sys_get_temp_dir().'/a2ui-'.bin2hex(random_bytes(16));
        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException('Cannot create private prompt directory.');
        }
        $server = null;
        $cleanup = static function () use (&$server, $dir): void {
            if (is_resource($server)) {
                proc_terminate($server);
                proc_close($server);
            }
            foreach (['session', 'pending', 'answer'] as $file) {
                if (is_file($dir.'/'.$file)) {
                    unlink($dir.'/'.$file);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        };
        // Interrupting a waiting CLI must release the child and its private session.
        $signals = [];
        if (function_exists('pcntl_async_signals')) {
            $async = pcntl_async_signals(true);
            foreach ([SIGINT, SIGTERM] as $signal) {
                $signals[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, static function (): void {
                    throw new \RuntimeException('Browser prompt interrupted.');
                });
            }
        }

        try {
            $socket = stream_socket_server('tcp://127.0.0.1:0');
            if (!$socket) {
                throw new \RuntimeException('Cannot reserve a local port.');
            }
            $host = stream_socket_get_name($socket, false);
            fclose($socket);
            $token = bin2hex(random_bytes(24));
            $session = compact('json', 'host', 'token', 'previews', 'files', 'references') + [
                'parser' => (new \ReflectionClass(Form::class))->getFileName(),
                'stimulus' => realpath($this->stimulus),
                'expires' => time() + $timeout,
            ];
            if (false === file_put_contents($dir.'/session', json_encode($session, JSON_THROW_ON_ERROR))) {
                throw new \RuntimeException('Cannot initialize prompt.');
            }
            $router = dirname(__DIR__, 2).'/resources/a2ui/router.php';
            $server = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $host, '-t', dirname($router), $router], [
                ['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w'],
            ], $pipes, $dir, ['A2UI_DIR' => $dir]);
            if (!is_resource($server)) {
                throw new \RuntimeException('Could not launch local prompt.');
            }
            $url = 'http://'.$host.'/'.$token.'/';
            $ready = false;
            for ($attempt = 0; $attempt < 60 && proc_get_status($server)['running']; ++$attempt) {
                usleep(50000);
                if ($probe = @stream_socket_client('tcp://'.$host, timeout: 0.1)) {
                    fclose($probe);
                    $ready = true;
                    break;
                }
            }
            if (!$ready || !proc_get_status($server)['running']) {
                throw new \RuntimeException('Local prompt did not start.');
            }
            fwrite(STDERR, "Open $url\n");
            if ($open) {
                $launcher = 'Darwin' === PHP_OS_FAMILY ? '/usr/bin/open' : '/usr/bin/xdg-open';
                if (is_executable($launcher)) {
                    $browser = proc_open([$launcher, $url], [STDIN, STDERR, STDERR], $pipes);
                    if (is_resource($browser)) {
                        proc_close($browser);
                    }
                }
            }
            while (true) {
                if (is_file($dir.'/answer')) {
                    $answer = json_decode(file_get_contents($dir.'/answer'), true, 16, JSON_THROW_ON_ERROR);
                    // Let the browser receive its final response before stopping the listener.
                    usleep(200000);

                    return null === $answer ? null : $form->action($answer);
                }
                if (time() >= $session['expires']) {
                    throw new \RuntimeException('Browser prompt timed out.');
                }
                if (!proc_get_status($server)['running']) {
                    throw new \RuntimeException('Prompt server exited before submission.');
                }
                usleep(75000);
            }
        } finally {
            foreach ($signals as $signal => $handler) {
                pcntl_signal($signal, $handler);
            }
            if ($signals) {
                pcntl_async_signals($async);
            }
            $cleanup();
        }
    }
}
