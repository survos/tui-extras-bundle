<?php

declare(strict_types=1);

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$title = $form->lines[0] ?? 'Review choices';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo $escape($title); ?></title>
<link rel="icon" href="data:,">
<link rel="stylesheet" href="review.css">
<script type="module" src="review.js"></script>
</head>
<body>
<main data-controller="review" data-action="play->review#solo:capture">
<header><span class="mark" aria-hidden="true">✳</span> Review <span class="local">Local session</span></header>
<section data-review-target="question">
<aside>
<h1><?php echo $escape($title); ?></h1>
<?php foreach (array_slice($form->lines, 1) as $line) { ?>
<p><?php echo $escape($line); ?></p>
<?php } ?>
<?php foreach ($session['references'] as $label => $url) { ?>
<a href="<?php echo $escape($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo $escape($label); ?> ↗</a>
<?php } ?>
</aside>
<form data-review-target="form" data-action="submit->review#submit" method="post">
<?php foreach ($form->fields as $path => $field) { ?>
<fieldset data-field="<?php echo $escape($path); ?>">
<legend><?php echo $escape($field['label']); ?><?php if ($field['multiple']) { ?><small>Optional</small><?php } ?></legend>
<?php if (!$field['options']) { ?>
<input class="text" name="<?php echo $escape($path); ?>" aria-label="<?php echo $escape($field['label']); ?>" required maxlength="512" autocomplete="off" value="<?php echo $escape($form->initial[$path]); ?>" data-action="input->review#validate">
<?php } else { ?>
<div class="choices <?php echo $field['multiple'] ? 'multi' : ''; ?> <?php echo isset($session['previews'][$path]) ? 'gallery' : ''; ?>">
<?php foreach ($field['options'] as $key => $label) {
    $assets = $session['previews'][$path][$key] ?? []; ?>
<div class="choice">
<label>
<input type="<?php echo $field['multiple'] ? 'checkbox' : 'radio'; ?>" name="<?php echo $escape($path); ?>" value="<?php echo $escape($key); ?>" <?php echo $field['multiple'] ? '' : 'required'; ?> <?php echo in_array($key, $form->initial[$path], true) ? 'checked' : ''; ?>>
<?php if (isset($assets['image'])) { ?>
<img src="<?php echo $escape($assets['image']); ?>" alt="">
<?php } ?>
<span><?php echo $escape($label); ?></span>
</label>
<?php if (isset($assets['audio'])) { ?>
<audio controls preload="none" aria-label="<?php echo $escape($label); ?>" src="<?php echo $escape($assets['audio']); ?>"></audio>
<?php } ?>
<?php if (isset($assets['reference'])) { ?>
<a href="<?php echo $escape($assets['reference']); ?>" target="_blank" rel="noopener noreferrer">View reference ↗</a>
<?php } ?>
</div>
<?php } ?>
</div>
<?php } ?>
</fieldset>
<?php } ?>
<div class="actions"><button type="button" data-action="review#cancel">Cancel</button><button type="submit" disabled><?php echo $escape($form->caption); ?> <span aria-hidden="true">→</span></button></div>
<p role="alert" data-review-target="error"></p>
<noscript>Enable JavaScript to respond.</noscript>
</form>
</section>
<section hidden data-review-target="receipt" tabindex="-1" class="receipt">
<h1 data-review-target="status"></h1><p>You can close this window now.</p>
</section>
</main>
</body>
</html>
