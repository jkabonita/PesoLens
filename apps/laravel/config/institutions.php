<?php

$directory = env('PESOLENS_BRANDMARK_DIR');
$catalog = $directory && is_file($directory.'/brandmarks.json') ? $directory.'/brandmarks.json' : resource_path('data/brandmarks.json');

return ['logos' => json_decode(file_get_contents($catalog), true)];
