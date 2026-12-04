<?php
// Copies the CRS application into the WMS as the App\Crs module.
// Usage: php port-crs.php <crs-root> <wms-root>
// Re-runnable: it overwrites what it wrote before. It never runs CRS code.

[$_, $crs, $wms] = $argv;
$crs = rtrim(str_replace('\\', '/', $crs), '/');
$wms = rtrim(str_replace('\\', '/', $wms), '/');

// Tenancy and the central (multi-tenant) panel stay behind: Baitulmaal is the only tenant.
$skipApp = [
    'TenancyDatabaseManager.php',
    'Providers/TenancyServiceProvider.php',
    'Providers/Filament/CentralPanelProvider.php',
    'Filament/Central/',
    'Http/Middleware/InitializeTenantFromUser.php',
    'Http/Middleware/SetTenantRouteDefaults.php',
    'Filament/Resources/TenantResource.php',
    'Filament/Resources/TenantResource/',
    'Filament/Pages/ManageTenants.php',
];
$skipViews = ['errors/', 'vendor/', 'welcome.blade.php'];

function files(string $dir): array {
    $out = [];
    if (! is_dir($dir)) return $out;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $out[] = str_replace('\\', '/', $f->getPathname());
    sort($out);
    return $out;
}
function skipped(string $rel, array $skip): bool {
    foreach ($skip as $s) if ($rel === $s || (str_ends_with($s, '/') && str_starts_with($rel, $s))) return true;
    return false;
}
function put(string $path, string $body): void {
    if (! is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
    file_put_contents($path, $body);
}

// ---- view name map -------------------------------------------------------
$viewMap = [];      // old dotted name => new dotted name
$componentMap = []; // old x- tag name => new x- tag name
$viewFiles = [];
foreach (files("$crs/resources/views") as $f) {
    $rel = substr($f, strlen("$crs/resources/views/"));
    if (skipped($rel, $skipViews) || ! str_ends_with($rel, '.blade.php')) continue;
    $name = str_replace('/', '.', substr($rel, 0, -10));
    if (str_starts_with($rel, 'components/')) {
        $new = 'components.crs.'.substr($name, 11);
        $tag = substr($name, 11);
        $componentMap[$tag] = 'crs.'.$tag;
        $dest = "$wms/resources/views/components/crs/".substr($rel, 11);
    } else {
        $new = 'crs.'.$name;
        $dest = "$wms/resources/views/crs/$rel";
    }
    $viewMap[$name] = $new;
    $viewFiles[$f] = $dest;
}
// Longest first, so 'a.b.c' is replaced before 'a.b'.
uksort($viewMap, fn ($a, $b) => strlen($b) <=> strlen($a));
uksort($componentMap, fn ($a, $b) => strlen($b) <=> strlen($a));

function transform(string $s, array $viewMap, array $componentMap): string {
    // Namespaces: App\X -> App\Crs\X (double-escaped strings first).
    $s = preg_replace('/(?<![A-Za-z0-9_\\\\])App\\\\\\\\(?!Crs\\\\)/', 'App\\\\\\\\Crs\\\\\\\\', $s);
    $s = preg_replace('/(?<![A-Za-z0-9_])(\\\\?)App\\\\(?!\\\\|Crs\\\\)/', '$1App\\\\Crs\\\\', $s);
    $s = preg_replace('/^namespace App;/m', 'namespace App\\Crs;', $s);
    // Paths into the app and resources folders.
    $s = preg_replace("/app_path\\((['\"])(?!Crs\\/)/", 'app_path($1Crs/', $s);
    $s = str_replace(["'resources/css/filament/admin/", "'resources/css/filament/program-map.css'", "'resources/js/filament/", "'resources/js/attachment-workbook.js'"], ["'resources/css/filament/crs/", "'resources/css/filament/crs/program-map.css'", "'resources/js/crs/", "'resources/js/crs/attachment-workbook.js'"], $s);
    $s = str_replace("resource_path('data/", "resource_path('data/crs/", $s);
    // The panel becomes 'crs' at /crs.
    $s = str_replace(["'filament.admin.", '"filament.admin.', "getPanel('admin')", "Filament::getPanel(\"admin\")"], ["'filament.crs.", '"filament.crs.', "getPanel('crs')", "Filament::getPanel(\"crs\")"], $s);
    $s = preg_replace("#(['\"])/admin(/|['\"])#", '$1/crs$2', $s);
    // Filament 5.12 (here since 4 December 2026) types Page::getBreadcrumb()
    // as ?string, which "string|Htmlable" and an untyped override break. Every
    // CRS override returns a plain string.
    $s = preg_replace('/function getBreadcrumb\(\)(\s*:\s*[^\{\n]+?)?(\s*)\{/', 'function getBreadcrumb(): ?string$2{', $s);
    // View names, only where quoted exactly.
    foreach ($viewMap as $old => $new) {
        $q = preg_quote($old, '/');
        $s = preg_replace("/(['\"])$q\\1/", "\${1}$new\${1}", $s);
    }
    // Anonymous components: <x-name ...> and </x-name>.
    foreach ($componentMap as $old => $new) {
        $q = preg_quote($old, '/');
        $s = preg_replace("/(<\\/?x-)$q(?=[\\s>\\/])/", "\${1}$new", $s);
    }
    return $s;
}

// The CRS 'projects' table clashes with the wells one, so it is crs_projects
// here. Only table uses are renamed; relation names ('projects' in withCount,
// Module::make) stay as they are.
function tables(string $s): string {
    $s = preg_replace("/(?<!make\\(|withCount\\(|has\\(|relationship\\()'projects( as |')/", "'crs_projects\$1", $s);
    // Not the word on screen: the dashboard's "1 project / 2 projects" (CRS
    // 7c05de7, 2 December 2026) read "crs_projects" on the test copy.
    $s = preg_replace("/'project' : 'crs_projects'/", "'project' : 'projects'", $s);
    // Qualified columns in SQL and query-builder strings: projects.id, (projects.x
    $s = preg_replace('/(?<![\\w$>\\\\.-])projects\\.(?=[a-z_])/', 'crs_projects.', $s);
    return $s;
}

// Public files the CRS links to live under public/crs-assets (public/crs would
// shadow the /crs panel: the web server would treat /crs as a folder).
function assets(string $s): string {
    return preg_replace("/asset\\((['\"])(?!crs-assets\\/|resources\\/|storage\\/)/", 'asset($1crs-assets/', $s);
}

// The CRS app/Models/User.php that HasCrsAccount was taken from (merge day 3).
const CRS_USER_SHA1 = '2dcf850d82c85edf65abda0c6e36f8b9efb123e9';

const USER_ALIAS = <<<'PHP'
<?php

declare(strict_types=1);

// Written by tools/crs/port-crs.php. The CRS and the wells module share one
// users table and one model; CRS code that names App\Crs\Models\User gets
// App\Models\User. The CRS behaviour is in App\Models\Concerns\HasCrsAccount.
// AppServiceProvider registers the same alias, for an authoritative classmap.

if (! class_exists('App\Crs\Models\User', false)) {
    class_alias(App\Models\User::class, 'App\Crs\Models\User');
}

PHP;

// Targeted edits, applied after the generic transform. Each must match, or the port stops.
$patches = [
    'Models/Tenant.php' => [
        ["use Stancl\\Tenancy\\Database\\Concerns\\HasDatabase;\nuse Stancl\\Tenancy\\Database\\Concerns\\HasDomains;\n", ''],
        ["    use HasDatabase, HasDomains;\n", ''],
        ["class Tenant extends Model\n{\n", "class Tenant extends Model\n{\n    // Single-tenant now (Baitulmaal only): the tenancy package is gone, the row stays.\n"],
    ],
    'Models/Project.php' => [
        ["class Project extends Model\n{\n", "class Project extends Model\n{\n    // 'projects' is the wells table; CRS programmes live in crs_projects.\n    protected \$table = 'crs_projects';\n\n"],
    ],
    'Providers/Filament/AdminPanelProvider.php' => [
        // One sign-in for both modules: the CRS panel has no login or
        // password-reset pages of its own. Guests go to the shared /login.
        ["            ->login(CustomLogin::class)\n            ->loginRouteSlug('login')\n", ''],
        ["            ->passwordReset(\n                CustomRequestPassword::class,\n                CustomResetPassword::class,\n            )\n", ''],
        ["            ->default()\n            ->authGuard('web')\n            ->id('admin')\n            ->path('admin')\n", "            ->id('crs')\n            ->path('crs')\n            // One search across both modules, Ctrl K / Cmd K: see App\\Platform\\Search.\n            ->globalSearch(\\App\\Platform\\Search\\PlatformSearchProvider::class)\n            ->globalSearchKeyBindings(['mod+k'])\n            ->bootUsing(function (): void {\n                // CRS forms lay every group out full width. Set here, not app-wide,\n                // so the wells forms keep their own layout.\n                Fieldset::configureUsing(fn (Fieldset \$fieldset) => \$fieldset->columnSpanFull());\n                Grid::configureUsing(fn (Grid \$grid) => \$grid->columnSpanFull());\n                Section::configureUsing(fn (Section \$section) => \$section->columnSpanFull());\n            })\n"],
        ["use Filament\\PanelProvider;\n", "use Filament\\PanelProvider;\nuse Filament\\Schemas\\Components\\Fieldset;\nuse Filament\\Schemas\\Components\\Grid;\nuse Filament\\Schemas\\Components\\Section;\n"],
        ["            ->databaseNotifications(livewireComponent: AdminDatabaseNotifications::class)\n", "            // \"Water Wells | CRS\" by the logo, the same in both modules (one sign-in).\n            ->renderHook(\n                PanelsRenderHook::TOPBAR_LOGO_AFTER,\n                fn (): View => view('platform.module-switcher'),\n            )\n            ->databaseNotifications(livewireComponent: AdminDatabaseNotifications::class)\n"],
    ],
    // One users table for both modules (merge day 3).
    'Filament/Resources/UserResource.php' => [
        ["    protected static bool \$isScopedToTenant = false;\n", "    protected static bool \$isScopedToTenant = false;\n\n    // One users table for both modules. Partner logins belong to the wells\n    // partners and never open the CRS.\n    public static function getEloquentQuery(): \\Illuminate\\Database\\Eloquent\\Builder\n    {\n        return parent::getEloquentQuery()->where(fn (\\Illuminate\\Database\\Eloquent\\Builder \$q) => \$q->whereNull('role')->orWhere('role', '!=', \\App\\Enums\\UserRole::Partner->value));\n    }\n"],
        // Name, email and password are shared with the wells: see App\Platform\SignInDetails.
        ["                        TextInput::make('name')\n                            ->label('Full Name')\n", "                        TextInput::make('name')\n                            ->label('Full Name')\n                            ->disabled(fn (User \$record): bool => \\App\\Platform\\SignInDetails::lockedFor(\$record))\n                            ->helperText(fn (User \$record): ?string => \\App\\Platform\\SignInDetails::lockedFor(\$record) ? \\App\\Platform\\SignInDetails::LOCKED_HINT : null)\n"],
        ["                        TextInput::make('email')\n                            ->label('Email Address')\n", "                        TextInput::make('email')\n                            ->label('Email Address')\n                            ->disabled(fn (User \$record): bool => \\App\\Platform\\SignInDetails::lockedFor(\$record))\n"],
        ["                        TextInput::make('password')\n                            ->label('Password')\n", "                        TextInput::make('password')\n                            ->label('Password')\n                            ->disabled(fn (User \$record): bool => \\App\\Platform\\SignInDetails::lockedFor(\$record))\n"],
        // Delete takes away the CRS access; the account goes only if it opens nothing else.
        ["                DeleteAction::make()\n                    ->badge()\n", "                DeleteAction::make()\n                    ->badge()\n                    ->using(fn (User \$record): bool => \\App\\Platform\\AccountRemoval::remove(\$record, \\App\\Platform\\Module::Crs))\n"],
        ["                        ->each->delete()),\n", "                        ->each(fn (User \$u): bool => \\App\\Platform\\AccountRemoval::remove(\$u, \\App\\Platform\\Module::Crs))),\n"],
    ],
    // A programme's wells, live from the wells module and read-only here: see App\Platform\Wells\CrsProgrammeWells.
    'Filament/Resources/ProjectResource/Tables/ProjectTable.php' => [
        ["                    ->alignCenter(),\n\n            ])\n            // ->defaultSort(", "                    ->alignCenter(),\n\n                \\App\\Platform\\Wells\\CrsProgrammeWells::column(),\n\n            ])\n            // ->defaultSort("],
        ["            ->filters([\n                SelectFilter::make('country')\n", "            ->filters([\n                \\App\\Platform\\Wells\\CrsProgrammeWells::filter(),\n\n                SelectFilter::make('country')\n"],
    ],
    'Filament/Resources/ProjectResource/Schemas/ProjectForm.php' => [
        ["                Section::make('General Notes')\n", "                \\App\\Platform\\Wells\\CrsProgrammeWells::section(),\n\n                Section::make('General Notes')\n"],
    ],
    'Filament/Resources/ProjectResource/Infolists/ProjectInfolist.php' => [
        ["                Section::make('General Notes')\n", "                \\App\\Platform\\Wells\\CrsProgrammeWells::section(),\n\n                Section::make('General Notes')\n"],
    ],
    // The dashboard PDF (CRS bf98594) asks every dashboard widget for its
    // figures; the wells pipeline card has none to give, so it is left out.
    'Exports/DashboardPdf.php' => [
        ["            if (! \$widget::canView()) {\n", "            if (! \$widget::canView() || ! method_exists(\$widget, 'exportData')) {\n"],
    ],
    // The wells pipeline card under the key figures (mockup screen 3): see App\Platform\Wells\WellsPipelineWidget.
    'Filament/Pages/Dashboard.php' => [
        ["            KeyFiguresWidget::class,\n", "            KeyFiguresWidget::class,\n\n            \\App\\Platform\\Wells\\WellsPipelineWidget::class,\n"],
    ],
    // One running number per year shared with the wells: see App\Platform\ProgrammeNumbers.
    'Support/ProjectCode.php' => [
        ["        \$max = DB::table('crs_projects')\n            ->where('project_code', 'like', \"P-%-%-{\$year}-%\")\n            ->selectRaw('MAX(CAST(RIGHT(project_code, 5) AS UNSIGNED)) as m')\n            ->value('m');\n\n        return ((int) \$max) + 1;\n", "        // One counter with the wells since the merge: see App\\Platform\\ProgrammeNumbers.\n        return \\App\\Platform\\ProgrammeNumbers::next(\$year);\n"],
    ],
    // maatwebsite/excel 4 typed the binder method.
    'Support/SafeExcelValueBinder.php' => [
        ["    public function bindValue(Cell \$cell, \$value)\n", "    public function bindValue(Cell \$cell, mixed \$value): bool\n"],
    ],
    'Listeners/LogSuccessfulLogin.php' => [
        ["    public function handle(object \$event): void\n    {\n", "    public function handle(object \$event): void\n    {\n        // One sign-in for both modules: only CRS users' sign-ins are CRS activity.\n        if (! (\$event->user instanceof \\App\\Models\\User) || ! \$event->user->hasCrsAccess()) {\n            return;\n        }\n\n"],
    ],
    'Listeners/LogSuccessfulLogout.php' => [
        ["    public function handle(object \$event): void\n    {\n", "    public function handle(object \$event): void\n    {\n        // One sign-in for both modules: only CRS users' sign-outs are CRS activity.\n        if (! (\$event->user instanceof \\App\\Models\\User) || ! \$event->user->hasCrsAccess()) {\n            return;\n        }\n\n"],
    ],
    'Providers/AppServiceProvider.php' => [
        ["        Fieldset::configureUsing(fn(Fieldset \$fieldset) => \$fieldset->columnSpanFull());\n        Grid::configureUsing(fn(Grid \$grid) => \$grid->columnSpanFull());\n        Section::configureUsing(fn(Section \$section) => \$section->columnSpanFull());\n", "        // Full-width form groups are set by the CRS panel itself (bootUsing).\n"],
        ["        \$this->app->bind(UniqueIdentifierGenerator::class, UUIDGenerator::class);\n", ''],
        ["use Stancl\\Tenancy\\Contracts\\TenantWithDatabase;\nuse Stancl\\Tenancy\\Contracts\\UniqueIdentifierGenerator;\nuse Stancl\\Tenancy\\Database\\DatabaseManager;\nuse Stancl\\Tenancy\\DatabaseConfig;\nuse Stancl\\Tenancy\\UUIDGenerator;\n", ''],
    ],
];

$written = 0;
// ---- app ------------------------------------------------------------------
foreach (files("$crs/app") as $f) {
    $rel = substr($f, strlen("$crs/app/"));
    if (skipped($rel, $skipApp)) continue;
    // Both modules share one users table and one model (App\Models\User);
    // the CRS model's behaviour lives in App\Models\Concerns\HasCrsAccount.
    if ($rel === 'Models/User.php') {
        if (sha1(str_replace("\r\n", "\n", file_get_contents($f))) !== CRS_USER_SHA1) {
            fwrite(STDERR, "NOTE: the CRS User model changed since the merge. Bring the change into app/Models/Concerns/HasCrsAccount.php, then update CRS_USER_SHA1.\n");
        }
        put("$wms/app/Crs/Models/User.php", USER_ALIAS);
        $written++;
        continue;
    }
    $body = tables(assets(transform(file_get_contents($f), $viewMap, $componentMap)));
    foreach ($patches[$rel] ?? [] as [$from, $to]) {
        $body = str_replace("\r\n", "\n", $body);
        if (! str_contains($body, $from)) { fwrite(STDERR, "PATCH FAILED in $rel:\n$from\n"); exit(1); }
        $body = str_replace($from, $to, $body);
    }
    put("$wms/app/Crs/$rel", $body);
    $written++;
}
// ---- public assets --------------------------------------------------------
$skipPublic = ['index.php', '.htaccess', 'robots.txt', 'build/', 'default.php', 'default.php.old.php', 'hot', 'storage', 'projects_count)'];
foreach (files("$crs/public") as $f) {
    $rel = substr($f, strlen("$crs/public/"));
    if (skipped($rel, $skipPublic) || str_starts_with($rel, 'storage/')) continue;
    if (! is_dir(dirname("$wms/public/crs-assets/$rel"))) mkdir(dirname("$wms/public/crs-assets/$rel"), 0777, true);
    copy($f, "$wms/public/crs-assets/$rel");
    $written++;
}
// ---- views ----------------------------------------------------------------
foreach ($viewFiles as $src => $dest) {
    put($dest, assets(transform(file_get_contents($src), $viewMap, $componentMap)));
    $written++;
}
// ---- css / js / data -------------------------------------------------------
foreach (files("$crs/resources/css/filament/admin") as $f) {
    $rel = substr($f, strlen("$crs/resources/css/filament/admin/"));
    $body = file_get_contents($f);
    $body = str_replace(['/app/Filament/', '/resources/views/filament/', '/resources/views/livewire/', '/resources/views/components/'], ['/app/Crs/Filament/', '/resources/views/crs/filament/', '/resources/views/crs/livewire/', '/resources/views/components/crs/'], $body);
    put("$wms/resources/css/filament/crs/$rel", $body);
    $written++;
}
if (is_file("$crs/resources/css/filament/program-map.css")) { put("$wms/resources/css/filament/crs/program-map.css", file_get_contents("$crs/resources/css/filament/program-map.css")); $written++; }
foreach (files("$crs/resources/js/filament") as $f) { put("$wms/resources/js/crs/".substr($f, strlen("$crs/resources/js/filament/")), file_get_contents($f)); $written++; }
// The discussion's Excel preview (CRS, 28 November 2026) is its own Vite
// entry with a worker and a stylesheet, outside resources/js/filament.
foreach (['attachment-workbook.js', 'attachment-workbook.worker.js'] as $js) {
    if (! is_file("$crs/resources/js/$js")) continue;
    put("$wms/resources/js/crs/$js", str_replace(["'../css/attachment-workbook.css'", ' /licenses/sheetjs.txt'], ["'../../css/crs/attachment-workbook.css'", ' /crs-assets/licenses/sheetjs.txt'], file_get_contents("$crs/resources/js/$js")));
    $written++;
}
if (is_file("$crs/resources/css/attachment-workbook.css")) { put("$wms/resources/css/crs/attachment-workbook.css", file_get_contents("$crs/resources/css/attachment-workbook.css")); $written++; }
foreach (files("$crs/resources/data") as $f) { put("$wms/resources/data/crs/".substr($f, strlen("$crs/resources/data/")), file_get_contents($f)); $written++; }
// ---- config (only files the WMS does not have) ----------------------------
// laravel-permission is on v8 here; the CRS config is v6 (two keys short).
$permissionConfig = "$wms/vendor/spatie/laravel-permission/config/permission.php";
if (is_file($permissionConfig)) { put("$wms/config/permission.php", file_get_contents($permissionConfig)); $written++; }
foreach (['filament-shield', 'backup', 'excel', 'dompdf', 'guidance', 'program-discussion'] as $c) {
    $src = "$crs/config/$c.php";
    if (! is_file($src)) continue;
    if (is_file("$wms/config/$c.php") && ! str_contains(file_get_contents("$wms/config/$c.php"), 'Ported from the CRS')) { echo "skip config $c (WMS has one)\n"; continue; }
    put("$wms/config/$c.php", "<?php\n\n// Ported from the CRS.\n".substr(transform(file_get_contents($src), $viewMap, $componentMap), 5));
    $written++;
}

echo "written $written files; ".count($viewMap)." views; ".count($componentMap)." components\n";
