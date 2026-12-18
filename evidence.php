<?php if (!isset($files)) { http_response_code(404); exit; } ?>
<!doctype html>
<html lang="id">
<head>
        <link rel="icon" type="image/png" href="favicon.png">
<meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Foto Eviden · Logbook</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<link rel="stylesheet" href="dashboard.css?v=<?= filemtime(__DIR__.'/dashboard.css') ?>">
</head>
<body class="evidence-page">
    <main>
        <h1>Foto Eviden</h1>
        <?php if (!$files): ?>
            <p>Foto eviden tidak tersedia.</p>
        <?php else: ?>
            <?php foreach ($files as $file): ?>
                <figure>
                    <img loading="lazy" src="?file=<?= (int)$file['id'] ?>" alt="<?= e($file['name']) ?>">
                    <figcaption><?= e($file['name']) ?></figcaption>
                </figure>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>
</body>
</html>
