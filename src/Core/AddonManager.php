<?php

declare(strict_types=1);

namespace Pterodactyl\Core;

/**
 * Pure PHP Addon System Manager.
 *
 * Manages single-file .php addons stored in `<basePath>/addons/`.
 * Supports feature addons, theme addons, UI hooks, CSS/JS/HTML injections,
 * custom admin sidebar entries, custom routes, lifecycle callbacks, and
 * full compatibility / conflict checking.
 */
class AddonManager
{
    public const PANEL_VERSION = '1.0.0';
    public const MARKETPLACE_URL = 'http://maynathosting.ct.ws/ptero/addons';

    private static string $basePath = '';
    private static string $addonsDir = '';
    private static string $stateFile = '';
    private static bool $initialized = false;
    private static bool $booted = false;

    /** @var array<string, array<string, mixed>> */
    private static array $addons = [];

    /** @var array<string, array<int, string>> */
    private static array $hooks = [];

    /** @var array<int, array<string, mixed>> */
    private static array $adminNavItems = [];

    /** @var array<int, array<string, mixed>> */
    private static array $serverNavItems = [];

    /** @var array<int, string> */
    private static array $headStyles = [];

    /** @var array<int, string> */
    private static array $headHtml = [];

    /** @var array<int, string> */
    private static array $bodyScripts = [];

    /** @var array<int, string> */
    private static array $bodyHtml = [];

    /**
     * Initialize paths and ensure the addons directory exists.
     */
    public static function init(string $basePath): void
    {
        self::$basePath = rtrim($basePath, '/\\');
        self::$addonsDir = self::$basePath . DIRECTORY_SEPARATOR . 'addons';
        self::$stateFile = self::$addonsDir . DIRECTORY_SEPARATOR . '.addons_state.json';
        self::$initialized = true;

        self::ensureAddonsDir();
    }

    public static function getAddonsDir(): string
    {
        if (!self::$initialized) {
            self::init(dirname(__DIR__, 2));
        }
        return self::$addonsDir;
    }

    public static function getMarketplaceUrl(): string
    {
        return self::MARKETPLACE_URL;
    }

    private static function ensureAddonsDir(): void
    {
        if (!is_dir(self::$addonsDir)) {
            @mkdir(self::$addonsDir, 0755, true);
        }

        // Prevent direct HTTP access to addon PHP files
        $htaccess = self::$addonsDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_dir(self::$addonsDir) && !file_exists($htaccess)) {
            $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
            @file_put_contents($htaccess, $rules);
        }

        $indexFile = self::$addonsDir . DIRECTORY_SEPARATOR . 'index.html';
        if (is_dir(self::$addonsDir) && !file_exists($indexFile)) {
            @file_put_contents($indexFile, '');
        }
    }

    /**
     * Read enabled/disabled state map keyed by filename (e.g. "my-addon.php" => true).
     *
     * @return array<string, bool>
     */
    private static function loadState(): array
    {
        if (!file_exists(self::$stateFile)) {
            return [];
        }

        $raw = @file_get_contents(self::$stateFile);
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $state = [];
        foreach ($decoded as $file => $enabled) {
            $clean = self::sanitizeFilename((string)$file);
            if ($clean !== '') {
                $state[$clean] = (bool)$enabled;
            }
        }
        return $state;
    }

    /**
     * Persist addon enabled/disabled state.
     *
     * @param array<string, bool> $state
     */
    private static function saveState(array $state): bool
    {
        self::ensureAddonsDir();
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        return @file_put_contents(self::$stateFile, $json, LOCK_EX) !== false;
    }

    public static function sanitizeFilename(string $filename): string
    {
        $base = basename(str_replace('\\', '/', trim($filename)));
        $base = preg_replace('/[^a-zA-Z0-9._-]/', '-', $base) ?? '';
        $base = trim($base, '.-');
        if ($base === '') {
            return '';
        }
        if (!str_ends_with(strtolower($base), '.php')) {
            return '';
        }
        return $base;
    }

    /**
     * Safely load a single addon file and normalize its definition array.
     *
     * @return array<string, mixed>
     */
    private static function loadAddonFile(string $filePath, bool $enabled): array
    {
        $filename = basename($filePath);
        $fallbackId = strtolower(preg_replace('/[^a-z0-9_-]/', '-', pathinfo($filename, PATHINFO_FILENAME)) ?? 'addon');
        $fallbackName = ucwords(str_replace(['-', '_'], ' ', pathinfo($filename, PATHINFO_FILENAME)));

        $addon = [
            'filename' => $filename,
            'path' => $filePath,
            'id' => $fallbackId,
            'name' => $fallbackName,
            'version' => '1.0.0',
            'author' => 'Unknown',
            'description' => '',
            'type' => 'feature', // feature | theme | mixed
            'url' => self::MARKETPLACE_URL,
            'requires' => [
                'php' => null,
                'panel' => null,
                'addons' => [],
            ],
            'conflicts' => [],
            'provides' => [],
            'enabled' => $enabled,
            'size' => @filesize($filePath) ?: 0,
            'modified_at' => @filemtime($filePath) ?: 0,
            'load_error' => null,
            'compatibility_errors' => [],
            'compatibility_warnings' => [],
            'raw' => [],
        ];

        try {
            $result = (static function (string $__path) {
                return include $__path;
            })($filePath);

            if (!is_array($result)) {
                $addon['load_error'] = 'Addon file must return a PHP associative array (return [ ... ];).';
                return $addon;
            }

            $addon['raw'] = $result;

            if (!empty($result['id']) && is_string($result['id'])) {
                $cleanId = strtolower(trim($result['id']));
                $cleanId = preg_replace('/[^a-z0-9_-]/', '-', $cleanId) ?? $fallbackId;
                if ($cleanId !== '') {
                    $addon['id'] = $cleanId;
                }
            }

            if (!empty($result['name']) && is_string($result['name'])) {
                $addon['name'] = trim($result['name']);
            }
            if (!empty($result['version']) && is_string($result['version'])) {
                $addon['version'] = trim($result['version']);
            }
            if (!empty($result['author']) && is_string($result['author'])) {
                $addon['author'] = trim($result['author']);
            }
            if (isset($result['description']) && is_string($result['description'])) {
                $addon['description'] = trim($result['description']);
            }
            if (!empty($result['url']) && is_string($result['url'])) {
                $url = trim($result['url']);
                if (preg_match('#^https?://#i', $url)) {
                    $addon['url'] = $url;
                }
            }

            $type = strtolower((string)($result['type'] ?? 'feature'));
            if (!in_array($type, ['feature', 'theme', 'mixed'], true)) {
                $type = 'feature';
            }
            $addon['type'] = $type;

            // Normalize requires
            $requires = is_array($result['requires'] ?? null) ? $result['requires'] : [];
            $addon['requires'] = [
                'php' => !empty($requires['php']) && is_string($requires['php']) ? trim($requires['php']) : null,
                'panel' => !empty($requires['panel']) && is_string($requires['panel']) ? trim($requires['panel']) : null,
                'addons' => is_array($requires['addons'] ?? null)
                    ? array_values(array_unique(array_filter(array_map(
                        static fn($v) => strtolower(trim((string)$v)),
                        $requires['addons']
                    ))))
                    : [],
            ];

            // Normalize conflicts
            $addon['conflicts'] = is_array($result['conflicts'] ?? null)
                ? array_values(array_unique(array_filter(array_map(
                    static fn($v) => strtolower(trim((string)$v)),
                    $result['conflicts']
                ))))
                : [];

            // Normalize provides (themes automatically provide 'theme' so two themes conflict)
            $provides = is_array($result['provides'] ?? null)
                ? array_values(array_unique(array_filter(array_map(
                    static fn($v) => strtolower(trim((string)$v)),
                    $result['provides']
                ))))
                : [];
            if ($type === 'theme' && !in_array('theme', $provides, true)) {
                $provides[] = 'theme';
            }
            $addon['provides'] = $provides;
        } catch (\Throwable $e) {
            $addon['load_error'] = 'Error loading addon: ' . $e->getMessage();
        }

        return $addon;
    }

    /**
     * Check a version constraint like ">=8.1", "<=8.4", ">8.0", "<9.0", "=1.0.0", "1.0.0".
     */
    private static function satisfiesVersion(string $current, string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return true;
        }

        $operator = '>=';
        $version = $constraint;

        if (preg_match('/^(>=|<=|!=|==|>|<|=)\s*(.+)$/', $constraint, $m)) {
            $operator = $m[1] === '=' ? '==' : $m[1];
            $version = trim($m[2]);
        }

        return version_compare($current, $version, $operator);
    }

    /**
     * Compute compatibility errors and warnings across all installed addons.
     *
     * @param array<string, array<string, mixed>> $addons Keyed by filename
     */
    private static function evaluateCompatibility(array &$addons): void
    {
        // Build index by addon id
        $byId = [];
        foreach ($addons as $file => $addon) {
            $id = (string)$addon['id'];
            $byId[$id][] = $file;
        }

        foreach ($addons as $file => &$addon) {
            $errors = [];
            $warnings = [];

            if (!empty($addon['load_error'])) {
                $errors[] = (string)$addon['load_error'];
            }

            // 1. PHP version requirement
            $reqPhp = $addon['requires']['php'] ?? null;
            if ($reqPhp && !self::satisfiesVersion(PHP_VERSION, $reqPhp)) {
                $errors[] = sprintf(
                    'Requires PHP %s (current version: %s).',
                    $reqPhp,
                    PHP_VERSION
                );
            }

            // 2. Panel version requirement
            $reqPanel = $addon['requires']['panel'] ?? null;
            if ($reqPanel && !self::satisfiesVersion(self::PANEL_VERSION, $reqPanel)) {
                $errors[] = sprintf(
                    'Requires Panel %s (current version: %s).',
                    $reqPanel,
                    self::PANEL_VERSION
                );
            }

            // 3. Duplicate ID check
            $id = (string)$addon['id'];
            if (count($byId[$id] ?? []) > 1) {
                $others = array_values(array_filter($byId[$id], static fn($f) => $f !== $file));
                $errors[] = sprintf(
                    'Duplicate addon ID "%s" also declared in: %s.',
                    $id,
                    implode(', ', $others)
                );
            }

            // 4. Required addon dependencies
            foreach ($addon['requires']['addons'] ?? [] as $depId) {
                $depFiles = $byId[$depId] ?? [];
                if (empty($depFiles)) {
                    $errors[] = sprintf('Missing required addon dependency: "%s".', $depId);
                    continue;
                }
                $depActive = false;
                $depName = $depId;
                foreach ($depFiles as $df) {
                    $depName = (string)$addons[$df]['name'];
                    if (!empty($addons[$df]['enabled'])) {
                        $depActive = true;
                        break;
                    }
                }
                if (!$depActive) {
                    $warnings[] = sprintf(
                        'Requires addon "%s" (%s) to be activated.',
                        $depName,
                        $depId
                    );
                }
            }

            // 5. Explicit conflicts & exclusive capability conflicts (e.g. 'theme')
            foreach ($addons as $otherFile => $other) {
                if ($otherFile === $file) {
                    continue;
                }

                $otherId = (string)$other['id'];
                $otherName = (string)$other['name'];
                $otherState = !empty($other['enabled']) ? 'active' : 'installed';

                // Direct conflicts declared by either addon
                $explicitConflict = in_array($otherId, $addon['conflicts'] ?? [], true)
                    || in_array($id, $other['conflicts'] ?? [], true);

                if ($explicitConflict) {
                    $msg = sprintf(
                        'Incompatible with addon "%s" (%s, %s).',
                        $otherName,
                        $otherId,
                        $otherState
                    );
                    if (!empty($other['enabled']) || !empty($addon['enabled'])) {
                        $errors[] = $msg;
                    } else {
                        $errors[] = $msg;
                    }
                }

                // Shared exclusive capability conflict (e.g. both provide 'theme')
                $sharedProvides = array_intersect($addon['provides'] ?? [], $other['provides'] ?? []);
                foreach ($sharedProvides as $capability) {
                    $errors[] = sprintf(
                        'Not compatible with "%s" (%s, %s): both provide "%s" (only one can be active at a time).',
                        $otherName,
                        $otherId,
                        $otherState,
                        $capability
                    );
                }
            }

            $addon['compatibility_errors'] = array_values(array_unique($errors));
            $addon['compatibility_warnings'] = array_values(array_unique($warnings));
        }
        unset($addon);
    }

    /**
     * Scan the addons folder and reload all addon metadata + compatibility status.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function reload(): array
    {
        if (!self::$initialized) {
            self::init(dirname(__DIR__, 2));
        }

        self::ensureAddonsDir();
        $state = self::loadState();
        $addons = [];

        $files = glob(self::$addonsDir . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files, SORT_NATURAL | SORT_FLAG_CASE);

        foreach ($files as $filePath) {
            if (!is_file($filePath)) {
                continue;
            }
            $filename = basename($filePath);
            if ($filename === '' || str_starts_with($filename, '.')) {
                continue;
            }
            $enabled = (bool)($state[$filename] ?? false);
            $addons[$filename] = self::loadAddonFile($filePath, $enabled);
        }

        self::evaluateCompatibility($addons);
        self::$addons = $addons;

        return self::$addons;
    }

    /**
     * Return all discovered addons (reloading once if needed).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        if (empty(self::$addons) && !self::$booted) {
            return self::reload();
        }
        return self::$addons;
    }

    /**
     * Summary counts for the Admin Addons dashboard.
     *
     * @return array{total: int, active: int, inactive: int, incompatible: int}
     */
    public static function stats(): array
    {
        $addons = self::all();
        $total = count($addons);
        $active = 0;
        $inactive = 0;
        $incompatible = 0;

        foreach ($addons as $addon) {
            if (!empty($addon['enabled'])) {
                $active++;
            } else {
                $inactive++;
            }
            if (!empty($addon['compatibility_errors'])) {
                $incompatible++;
            }
        }

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive,
            'incompatible' => $incompatible,
        ];
    }

    /**
     * Boot all active, loadable addons (register hooks, assets, admin nav, callbacks).
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        self::$hooks = [];
        self::$adminNavItems = [];
        self::$serverNavItems = [];
        self::$headStyles = [];
        self::$headHtml = [];
        self::$bodyScripts = [];
        self::$bodyHtml = [];

        $addons = self::reload();

        foreach ($addons as $addon) {
            if (empty($addon['enabled']) || !empty($addon['load_error'])) {
                continue;
            }

            $raw = is_array($addon['raw'] ?? null) ? $addon['raw'] : [];

            // CSS injection
            if (!empty($raw['css'])) {
                $css = is_callable($raw['css']) ? (string)self::safeCall($raw['css']) : (string)$raw['css'];
                if (trim($css) !== '') {
                    self::$headStyles[] = "/* Addon: {$addon['id']} v{$addon['version']} */\n" . $css;
                }
            }

            // Head HTML injection
            if (!empty($raw['head_html'])) {
                $html = is_callable($raw['head_html']) ? (string)self::safeCall($raw['head_html']) : (string)$raw['head_html'];
                if (trim($html) !== '') {
                    self::$headHtml[] = $html;
                }
            }

            // JS injection
            if (!empty($raw['js'])) {
                $js = is_callable($raw['js']) ? (string)self::safeCall($raw['js']) : (string)$raw['js'];
                if (trim($js) !== '') {
                    self::$bodyScripts[] = "/* Addon: {$addon['id']} v{$addon['version']} */\n" . $js;
                }
            }

            // Body HTML injection
            if (!empty($raw['body_html'])) {
                $html = is_callable($raw['body_html']) ? (string)self::safeCall($raw['body_html']) : (string)$raw['body_html'];
                if (trim($html) !== '') {
                    self::$bodyHtml[] = $html;
                }
            }

            // Named UI hooks
            if (!empty($raw['hooks']) && is_array($raw['hooks'])) {
                foreach ($raw['hooks'] as $hookName => $handler) {
                    $hookName = trim((string)$hookName);
                    if ($hookName === '') {
                        continue;
                    }
                    $output = is_callable($handler) ? self::safeCall($handler) : $handler;
                    if (is_string($output) && $output !== '') {
                        self::$hooks[$hookName][] = $output;
                    }
                }
            }

            // Custom Admin Sidebar navigation items
            if (!empty($raw['admin_nav']) && is_array($raw['admin_nav'])) {
                foreach ($raw['admin_nav'] as $item) {
                    if (!is_array($item) || empty($item['label']) || empty($item['url'])) {
                        continue;
                    }
                    self::$adminNavItems[] = [
                        'label' => (string)$item['label'],
                        'url' => (string)$item['url'],
                        'tab' => (string)($item['tab'] ?? $addon['id']),
                        'icon' => isset($item['icon']) && is_string($item['icon']) ? $item['icon'] : null,
                        'addon_id' => $addon['id'],
                    ];
                }
            }

            // Custom Server subnav navigation items (displayed inside the 3-dots menu on the right)
            if (!empty($raw['server_nav']) && is_array($raw['server_nav'])) {
                foreach ($raw['server_nav'] as $item) {
                    if (!is_array($item) || empty($item['label']) || empty($item['url'])) {
                        continue;
                    }
                    self::$serverNavItems[] = [
                        'label' => (string)$item['label'],
                        'url' => (string)$item['url'],
                        'tab' => (string)($item['tab'] ?? $addon['id']),
                        'icon' => isset($item['icon']) && is_string($item['icon']) ? $item['icon'] : null,
                        'visible' => isset($item['visible']) && is_callable($item['visible']) ? $item['visible'] : null,
                        'addon_id' => $addon['id'],
                    ];
                }
            }

            // Custom boot callback
            if (!empty($raw['boot']) && is_callable($raw['boot'])) {
                self::safeCall($raw['boot']);
            }
        }
    }

    /**
     * Register custom routes declared by active addons.
     */
    public static function registerRoutes(Router $router): void
    {
        $addons = self::all();
        foreach ($addons as $addon) {
            if (empty($addon['enabled']) || !empty($addon['load_error'])) {
                continue;
            }
            $raw = is_array($addon['raw'] ?? null) ? $addon['raw'] : [];
            if (!empty($raw['routes']) && is_callable($raw['routes'])) {
                try {
                    ($raw['routes'])($router);
                } catch (\Throwable $e) {
                    // Isolate faulty addon route registration
                }
            }
        }
    }

    /**
     * Render addon CSS and head HTML injections.
     */
    public static function renderHead(): string
    {
        $out = '';
        if (!empty(self::$headHtml)) {
            $out .= implode("\n", self::$headHtml) . "\n";
        }
        if (!empty(self::$headStyles)) {
            $out .= "<style id=\"ptero-addon-styles\">\n" . implode("\n\n", self::$headStyles) . "\n</style>\n";
        }
        $out .= self::renderHook('head');
        return $out;
    }

    /**
     * Render addon body HTML and JS injections.
     */
    public static function renderBodyEnd(): string
    {
        $out = self::renderHook('body_end');
        if (!empty(self::$bodyHtml)) {
            $out .= implode("\n", self::$bodyHtml) . "\n";
        }
        if (!empty(self::$bodyScripts)) {
            $out .= "<script id=\"ptero-addon-scripts\">\n" . implode("\n\n", self::$bodyScripts) . "\n</script>\n";
        }
        return $out;
    }

    /**
     * Render a named hook's HTML output.
     */
    public static function renderHook(string $name): string
    {
        if (empty(self::$hooks[$name])) {
            return '';
        }
        return implode("\n", self::$hooks[$name]) . "\n";
    }

    /**
     * Return custom admin sidebar navigation items from active addons.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getAdminNavItems(): array
    {
        return self::$adminNavItems;
    }

    /**
     * Return custom server subnav navigation items from active addons,
     * filtered by each item's optional `visible($server, $user)` callback.
     *
     * @param array<string, mixed> $server
     * @param array<string, mixed>|null $user
     * @return array<int, array<string, mixed>>
     */
    public static function getServerNavItems(array $server, ?array $user = null): array
    {
        $items = [];
        $serverSlug = (string)($server['uuidShort'] ?? $server['uuid'] ?? $server['id'] ?? '');

        foreach (self::$serverNavItems as $item) {
            if (!empty($item['visible']) && is_callable($item['visible'])) {
                try {
                    $allowed = ($item['visible'])($server, $user);
                    if (!$allowed) {
                        continue;
                    }
                } catch (\Throwable) {
                    continue;
                }
            }

            $url = str_replace(
                ['{server}', '{uuid}', '{id}'],
                [$serverSlug, (string)($server['uuid'] ?? $serverSlug), (string)($server['id'] ?? $serverSlug)],
                (string)$item['url']
            );

            $items[] = [
                'label' => (string)$item['label'],
                'url' => $url,
                'tab' => (string)$item['tab'],
                'icon' => $item['icon'],
                'addon_id' => (string)$item['addon_id'],
            ];
        }

        return $items;
    }

    /**
     * Activate an addon by filename.
     * Blocks activation if it conflicts with another ACTIVE addon or fails hard requirements.
     *
     * @return array{ok: bool, message: string}
     */
    public static function enable(string $filename): array
    {
        $clean = self::sanitizeFilename($filename);
        $addons = self::reload();

        if ($clean === '' || !isset($addons[$clean])) {
            return ['ok' => false, 'message' => 'Addon file not found.'];
        }

        $addon = $addons[$clean];
        if (!empty($addon['enabled'])) {
            return ['ok' => true, 'message' => sprintf('Addon "%s" is already active.', $addon['name'])];
        }

        if (!empty($addon['load_error'])) {
            return ['ok' => false, 'message' => sprintf('Cannot activate "%s": %s', $addon['name'], $addon['load_error'])];
        }

        // Check PHP version requirement
        $reqPhp = $addon['requires']['php'] ?? null;
        if ($reqPhp && !self::satisfiesVersion(PHP_VERSION, $reqPhp)) {
            return [
                'ok' => false,
                'message' => sprintf('Cannot activate "%s": requires PHP %s (current: %s).', $addon['name'], $reqPhp, PHP_VERSION),
            ];
        }

        // Check Panel version requirement
        $reqPanel = $addon['requires']['panel'] ?? null;
        if ($reqPanel && !self::satisfiesVersion(self::PANEL_VERSION, $reqPanel)) {
            return [
                'ok' => false,
                'message' => sprintf('Cannot activate "%s": requires Panel %s (current: %s).', $addon['name'], $reqPanel, self::PANEL_VERSION),
            ];
        }

        // Check blocking conflicts with CURRENTLY ACTIVE addons
        foreach ($addons as $otherFile => $other) {
            if ($otherFile === $clean || empty($other['enabled'])) {
                continue;
            }
            if ((string)$other['id'] === (string)$addon['id']) {
                return [
                    'ok' => false,
                    'message' => sprintf('Cannot activate "%s": duplicate addon ID "%s" is already active (%s).', $addon['name'], $addon['id'], $otherFile),
                ];
            }
            if (in_array($other['id'], $addon['conflicts'] ?? [], true) || in_array($addon['id'], $other['conflicts'] ?? [], true)) {
                return [
                    'ok' => false,
                    'message' => sprintf('Cannot activate "%s": incompatible with active addon "%s". Deactivate "%s" first.', $addon['name'], $other['name'], $other['name']),
                ];
            }
            $sharedProvides = array_intersect($addon['provides'] ?? [], $other['provides'] ?? []);
            if (!empty($sharedProvides)) {
                $cap = implode(', ', $sharedProvides);
                return [
                    'ok' => false,
                    'message' => sprintf('Cannot activate "%s": conflicts with active addon "%s" (both provide "%s"). Deactivate "%s" first.', $addon['name'], $other['name'], $cap, $other['name']),
                ];
            }
        }

        $state = self::loadState();
        $state[$clean] = true;
        if (!self::saveState($state)) {
            return ['ok' => false, 'message' => 'Failed to save addon state file. Check write permissions on the addons/ directory.'];
        }

        // Invoke on_enable lifecycle callback if present
        $raw = is_array($addon['raw'] ?? null) ? $addon['raw'] : [];
        if (!empty($raw['on_enable']) && is_callable($raw['on_enable'])) {
            self::safeCall($raw['on_enable']);
        }

        self::reload();
        return ['ok' => true, 'message' => sprintf('Addon "%s" has been activated.', $addon['name'])];
    }

    /**
     * Deactivate an addon by filename.
     *
     * @return array{ok: bool, message: string}
     */
    public static function disable(string $filename): array
    {
        $clean = self::sanitizeFilename($filename);
        $addons = self::reload();

        if ($clean === '' || !isset($addons[$clean])) {
            return ['ok' => false, 'message' => 'Addon file not found.'];
        }

        $addon = $addons[$clean];
        $state = self::loadState();
        $state[$clean] = false;

        if (!self::saveState($state)) {
            return ['ok' => false, 'message' => 'Failed to save addon state file. Check write permissions on the addons/ directory.'];
        }

        $raw = is_array($addon['raw'] ?? null) ? $addon['raw'] : [];
        if (!empty($raw['on_disable']) && is_callable($raw['on_disable'])) {
            self::safeCall($raw['on_disable']);
        }

        self::reload();
        return ['ok' => true, 'message' => sprintf('Addon "%s" has been deactivated.', $addon['name'])];
    }

    /**
     * Permanently delete an addon .php file from disk and remove its state entry.
     *
     * @return array{ok: bool, message: string}
     */
    public static function delete(string $filename): array
    {
        $clean = self::sanitizeFilename($filename);
        $addons = self::reload();

        if ($clean === '' || !isset($addons[$clean])) {
            return ['ok' => false, 'message' => 'Addon file not found.'];
        }

        $addon = $addons[$clean];
        $filePath = self::getAddonsDir() . DIRECTORY_SEPARATOR . $clean;

        // Call on_delete lifecycle hook before removing the file
        $raw = is_array($addon['raw'] ?? null) ? $addon['raw'] : [];
        if (!empty($raw['on_delete']) && is_callable($raw['on_delete'])) {
            self::safeCall($raw['on_delete']);
        }

        if (is_file($filePath) && !@unlink($filePath)) {
            return ['ok' => false, 'message' => sprintf('Failed to delete file "%s". Check file permissions.', $clean)];
        }

        $state = self::loadState();
        unset($state[$clean]);
        self::saveState($state);

        self::reload();
        return ['ok' => true, 'message' => sprintf('Addon "%s" (%s) has been permanently deleted.', $addon['name'], $clean)];
    }

    /**
     * Validate and save an uploaded .php addon file into addons/.
     *
     * @param array<string, mixed> $file $_FILES entry
     * @return array{ok: bool, message: string, filename?: string}
     */
    public static function upload(array $file): array
    {
        self::ensureAddonsDir();

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => self::uploadErrorMessage((int)($file['error'] ?? UPLOAD_ERR_NO_FILE))];
        }

        $originalName = (string)($file['name'] ?? '');
        $tmpName = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);

        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            return ['ok' => false, 'message' => 'Addon file must be between 1 byte and 5 MB.'];
        }

        $cleanName = self::sanitizeFilename($originalName);
        if ($cleanName === '') {
            return ['ok' => false, 'message' => 'Invalid file type. Only .php addon files are allowed.'];
        }

        if (!is_uploaded_file($tmpName)) {
            return ['ok' => false, 'message' => 'Invalid file upload.'];
        }

        $content = @file_get_contents($tmpName);
        if ($content === false || !str_contains($content, '<?php')) {
            return ['ok' => false, 'message' => 'The uploaded file does not appear to be a valid PHP addon file (missing <?php tag).'];
        }

        // Optional syntax check if php CLI is executable
        if (function_exists('exec')) {
            $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
            if (!in_array('exec', $disabled, true)) {
                $output = [];
                $exitCode = 0;
                @exec('php -l ' . escapeshellarg($tmpName) . ' 2>&1', $output, $exitCode);
                if ($exitCode !== 0 && !empty($output)) {
                    $errText = trim(implode(' ', $output));
                    // Only fail if php actually reported a parse/syntax error (not "php: not found")
                    if (stripos($errText, 'Parse error') !== false || stripos($errText, 'syntax error') !== false) {
                        return ['ok' => false, 'message' => 'PHP syntax error in addon: ' . $errText];
                    }
                }
            }
        }

        $targetPath = self::getAddonsDir() . DIRECTORY_SEPARATOR . $cleanName;
        if (file_exists($targetPath)) {
            return [
                'ok' => false,
                'message' => sprintf('An addon file named "%s" already exists. Delete it first or rename the new file.', $cleanName),
            ];
        }

        if (!@move_uploaded_file($tmpName, $targetPath)) {
            return ['ok' => false, 'message' => 'Failed to move uploaded addon file to addons/ directory. Check write permissions.'];
        }

        // Keep newly uploaded addons inactive by default for safety
        $state = self::loadState();
        $state[$cleanName] = false;
        self::saveState($state);

        $addons = self::reload();
        $uploaded = $addons[$cleanName] ?? null;
        if ($uploaded && !empty($uploaded['load_error'])) {
            return [
                'ok' => true,
                'filename' => $cleanName,
                'message' => sprintf('Uploaded "%s" (inactive), but it reported a load error: %s', $cleanName, $uploaded['load_error']),
            ];
        }

        return [
            'ok' => true,
            'filename' => $cleanName,
            'message' => sprintf('Addon "%s" uploaded successfully! It is currently inactive — review it and click Activate to enable it.', $uploaded['name'] ?? $cleanName),
        ];
    }

    private static function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the maximum allowed size.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'Please select a .php addon file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload folder on server.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded file to disk.',
            default => 'An unknown error occurred during file upload.',
        };
    }

    /**
     * Safely invoke an addon callback so errors do not crash the panel.
     */
    private static function safeCall(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable) {
            return null;
        }
    }
}
