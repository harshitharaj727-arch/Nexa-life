<?php require_once __DIR__ . '/auth.php'; require_once __DIR__ . '/functions.php'; ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'NexaLife') ?></title>
  <link rel="stylesheet" href="/nexalife/assets/css/style.css">
  <link rel="stylesheet" href="/nexalife/assets/css/diary.css">
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
</head>
<body>
<div class="app-shell">
