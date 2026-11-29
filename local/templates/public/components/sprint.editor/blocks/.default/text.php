<?php
/** @var array $block */
$sanitizer = new CBXSanitizer();
$sanitizer->SetLevel(CBXSanitizer::SECURE_LEVEL_LOW);
$sanitizer->AddTags(['em' => ['style', 'id', 'class']]);
$sanitizer->ApplyDoubleEncode(false);

echo $sanitizer->SanitizeHtml(trim($block['value'] ?? ''));

