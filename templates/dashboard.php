<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    
    <?php
    $isDev = ($_ENV['APP_ENV'] ?? 'production') === 'development';
    
    if ($isDev) {
        // Development: Load from Vite dev server
        // Note: Vite root is 'resources', so paths are relative to that
        $vitePort = $_ENV['VITE_PORT'] ?? '5173';
        ?>
        <link rel="stylesheet" href="http://localhost:<?= $vitePort ?>/css/pico.css">
        <link rel="stylesheet" href="http://localhost:<?= $vitePort ?>/css/main.css">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@2/css/pico.colors.min.css">
        <script type="module" src="http://localhost:<?= $vitePort ?>/@vite/client"></script>
        <script type="module" src="http://localhost:<?= $vitePort ?>/js/main.js"></script>
        <?php
    } else {
        // Production: Load from built assets
        $manifestPath = __DIR__ . '/../public/assets/.vite/manifest.json';
        if (file_exists($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true);
            $mainEntry = $manifest['js/main.js'] ?? $manifest['resources/js/main.js'] ?? null;
            
            if ($mainEntry) {
                // CSS files
                if (isset($mainEntry['css'])) {
                    foreach ($mainEntry['css'] as $cssFile) {
                        echo '<link rel="stylesheet" href="/assets/' . htmlspecialchars($cssFile) . '">' . "\n";
                    }
                }
                
                // JavaScript file
                echo '<script type="module" src="/assets/' . htmlspecialchars($mainEntry['file']) . '"></script>' . "\n";
            }
        } else {
            // Fallback to CDN if manifest doesn't exist
            ?>
            <link rel="stylesheet" href="/assets/css/main.css">
            <link rel="stylesheet" href="/assets/css/pico.css">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@2/css/pico.colors.min.css">
            <script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/moment@2.29.4/moment.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/moment-timezone@0.5.43/builds/moment-timezone-with-data.min.js"></script>
            <?php
        }
    }
    ?>
</head>
<body>
    <div id="app">
        <!-- Vue.js app will be mounted here -->
    </div>
</body>
</html>
