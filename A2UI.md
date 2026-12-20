# Coffee break

From the root of a [TUI Extras checkout](https://github.com/survos/tui-extras-bundle), run

~~~sh
composer install
php demo/a2ui/coffee.php
php demo/a2ui/coffee.php --preview
asciinema play demo/a2ui/coffee.cast
~~~

Click a drink or scroll horizontally over the Drink row to cycle choices. Click any extras and the name field. Type Sam and click Preview order.

Shift-Tab moves back one field. For keyboard use, press Right for Latte, Tab for Extras, then Up or Down and Space to toggle each checkbox. All four extras are optional. Tab to the name field, type Sam, press Tab, then Enter to preview the order. Escape exits without an action. The demo prints JSON locally. No order is placed.

## Browser alternative

Install `survos/a2ui` alongside TUI Extras. The browser needs a local copy of the `@hotwired/stimulus` ES module. Use the Symfony Importmap copy in `assets/vendor/@hotwired/stimulus/stimulus.index.js` or set `A2UI_STIMULUS` to the absolute path of `node_modules/@hotwired/stimulus/dist/stimulus.js`. No CDN is used. The CLI uses PHP's built-in web server and needs proc_open on macOS or Linux. Media previews also use ext-fileinfo.

~~~sh
vendor/bin/browse a2ui --web
vendor/bin/browse a2ui --web --surface=question.json
cat question.json | vendor/bin/browse a2ui --web --surface=- --no-open
~~~

In a standalone TUI Extras checkout, substitute `php demo/a2ui/coffee.php` for `vendor/bin/browse a2ui`. The command opens a temporary loopback URL and waits. With `--no-open` it prints only the private URL to stderr. Keep this URL private. On submit, stdout receives one validated action. Cancel exits with no output. Closing the tab alone leaves the link usable until timeout (default ten minutes). On timeout the command fails. No worker, broker, external service or application route is needed.

To provide visual or audio choices, let trusted host code associate local files with existing field and option IDs. No extra fields go in the A2UI message. The browser never chooses a filesystem path or action name.

~~~php
use Survos\TuiExtrasBundle\Browser\BrowserPrompt;

$event = BrowserPrompt::local()->ask($json, [
    'voice' => [
        'take1' => ['audio' => $clip, 'image' => $portrait, 'reference' => $link],
    ],
], references: ['Scene notes' => $notesUrl]);
~~~

Use local PNG, JPEG, GIF or WebP images, or WAV, MP3, Ogg or M4A audio. Maximum size is 25 MB per file. Reference links can also be HTTPS URLs. Only the two checked-in coffee illustrations allow SVG. Previews are available for the lifetime of the question. The calling process is responsible for deciding whether to apply an action.

## Optional integration

The independent PHP library `survos/a2ui` parses the form. TUI Extras lists it in `suggest` and `require-dev`. Running `composer install` in a checkout includes the library for the demo.

In a consuming project with both packages installed, run `vendor/bin/browse a2ui`. Without the library, only this command reports a missing dependency. A consuming app must require the library itself to use the widget.

~~~php
use Survos\A2ui\Form;
use Survos\TuiExtrasBundle\Input\MouseInput;
use Survos\TuiExtrasBundle\Widget\A2uiFormWidget;
use Symfony\Component\Tui\Tui;

$tui = new Tui();
$event = null;
$widget = new A2uiFormWidget(Form::parse($json), static function (?array $action) use ($tui, &$event): void {
    $event = $action;
    $tui->stop();
});
$tui->add($widget)->setFocus($widget);
(new MouseInput())->run($tui, fullScreen: true);
~~~

The completion closure gets one action envelope or null on cancellation. The host owns authorization and dispatch. Use the [coffee fixture](demo/a2ui/coffee.json) as a template. The library accepts a single A2UI 1.0 createSurface with a Column, literal Text, single-choice and multi-select ChoicePicker inputs, TextField inputs, and one Button. See the [accepted A2UI profile](https://github.com/survos/a2ui#accepted-profile) for limits.

From the repository root, run `vendor/bin/phpunit --no-configuration --bootstrap tests/bootstrap.php tests` to test the bundle.
