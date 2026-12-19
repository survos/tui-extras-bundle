# Maintaining TUI Extras

This shared bundle supplies terminal widgets, table sources and input adapters. Keep command-specific data, routing, long-running jobs and authorization in the consuming application. See [the integration skill](skills/survos-tui-extras/SKILL.md) for a reusable screen composition.

## Before changing code

- In the monorepo, follow the parent guides. Edit `bu/tui-extras-bundle` directly. A consumer's vendor path may be a symlink. Leave unrelated packages and branch state alone.
- Check `composer.json` for the supported PHP and Symfony versions. The current targets are PHP 8.5 and Symfony 8.2. The original README describes an earlier TUI release. Verify signatures against the installed component.
- Preserve the kit base class, required kit dependency and Flex marker in `src/SurvosTuiExtrasBundle.php`. Keep optional bridges optional. Use strict types for PHP.
- Check the working commands first. `BrowseFunctionsCommand` shows a paged table, SQLite FTS5 and row detail. `BrowseFilesCommand` and `BrowseCommandsCommand` show tree navigation, preview, selection and help.
- Prefer native Symfony TUI widgets for standard layout and tabs. Extend this bundle when a reusable interaction or data adapter is missing.

## Regression checks

From this bundle in a prepared mono checkout run

```sh
composer validate --no-check-publish
../../vendor/bin/phpunit --no-configuration --bootstrap ../../vendor/autoload.php tests/Input
```

For a standalone checkout substitute a test runner and autoloader with this bundle and its dependencies installed. Exercise widgets with a small RenderContext before sending events. Include empty results, resize, navigation, selection and callbacks when they are affected. Test escape sequence parsing independently of a live terminal. Check keyboard-only use, focus, search and terminal restoration in an interactive demo for input changes.

The package declares its Mate skill directory in `extra.ai-mate.skills`. Keep the folder and frontmatter name identical. Consumers refresh their installed Composer package metadata before running Mate discovery. Do not edit generated agent directories.
