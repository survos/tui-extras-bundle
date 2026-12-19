---
name: survos-tui-extras
description: Use when building or reviewing a Symfony terminal browser, table, tree, detail pane or mouse-aware dashboard with survos/tui-extras-bundle.
license: MIT
---

# Compose a terminal browser

Start with the consuming command and its data. Look under `vendor/survos/tui-extras-bundle/src` in an app, or `src` in this package. The PHP namespace is `Survos\TuiExtrasBundle`. Match the installed Symfony TUI version.

## Choose the interaction

- For a hierarchy, use `Widget/TreeWidget` and `Model/TreeNode`. Bind `onCursorChange` for preview and `onSelect` for explicit selection. Check branch data before opening a file. See `Command/BrowseFilesCommand.php` and `Command/BrowseCommandsCommand.php`.
- For a list use `Widget/DataTableWidget`. Feed it `Source/ArrayTableSource` for a small snapshot, `Source/SqliteTableSource` for a queryable SQLite table, or `Source/FileSource` for bounded file listings. FileSource materializes matches in memory. See `Command/BrowseFunctionsCommand.php`.
- For a domain adapter implement `Contract/TuiTableSourceInterface`. Keep `count($search)` consistent with `rows($offset, $limit, $search, $sortBy, $sortDir)`. Return associative rows keyed by `Model/TuiColumn` keys. Keep stable identifiers separate from display order. Whitelist permitted sort fields.
- Use `Widget/DetailPanelWidget::setContent` or `setMarkdown` for previews. Supply an initial state. Bind `onRowChange` to read `TableRowChangeEvent::$row` for previews and `onSelect` for confirmation. Moving the cursor should never start a job or write to a record.

## Wire the screen

Use Symfony's horizontal ContainerWidget for a split view. Add the container to Tui, give the interactive child focus, and call `(new MouseInput())->run($tui)` from the bundle's Input namespace when mouse support is wanted. This owns terminal mouse setup and cleanup. Use native TabsWidget and TabItem for distinct workspaces on Symfony 8.2. Verify focus after switching.

For live data, keep jobs outside the input loop. DataTableWidget caches rows until its data is dirty or page height changes. Requesting a repaint alone does not guarantee a source reload. Decide how a new snapshot will replace the old view and preserve selection by ID. Keep work state independent of tab lifetime.

## Verify

Render into a bounded `Symfony\Component\Tui\Render\RenderContext` before testing selection. Start with `tests/Input/WidgetMouseTest.php` when available. Check keyboard and mouse navigation, a search with no hits, window resizing, and a clean quit. Report which paths ran headlessly and which were actually observed in a terminal.
