<?php

/*
 * xe-journal's tests: the prepared app/ (run bin/prepare.sh first) started the way phpxe-desktop starts it (its router,
 * a per-run token, the manifest's env, a temporary data folder), unpacked and then packed into app.phar like a release.
 *
 *   php tests/run.php            PHPXE_DESKTOP_REPO = a phpxe-desktop checkout (default ../phpxe-desktop)
 *                                XE_JOURNAL_SKIP_PACKED=1 skips the packed run (it takes a few minutes)
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$app = "$root/app";
$desktop = getenv('PHPXE_DESKTOP_REPO') ?: dirname($root) . '/phpxe-desktop';
$router = "$desktop/launcher/assets/router.php";
$library = "$desktop/php/src/Desktop.php";
foreach (["$app/vendor/autoload.php" => 'Run bin/prepare.sh first.', $router => 'Set PHPXE_DESKTOP_REPO to a phpxe-desktop checkout.'] as $file => $hint)
    if (!is_file($file))
    {
        fwrite(STDERR, "Missing $file. $hint\n");
        exit(2);
    }

$failures = 0;
$checks = 0;
function check(bool $ok, string $what): void
{
    global $failures, $checks;
    $checks++;
    if (!$ok)
    {
        $failures++;
        echo "  FAIL: $what\n";
    }
}

$temp = sys_get_temp_dir() . '/xe-journal-tests-' . bin2hex(random_bytes(4));
mkdir($temp, 0700, true);
register_shutdown_function(static function () use ($temp): void {
    global $failures;
    if ($failures > 0 && getenv('XE_JOURNAL_KEEP') === '1')
        echo "Kept $temp\n";
    elseif (is_dir($temp) && str_contains($temp, 'xe-journal-tests-'))
        remove($temp);
});

function remove(string $path): void
{
    if (is_link($path) || is_file($path))
    {
        unlink($path);
        return;
    }
    foreach (scandir($path) ?: [] as $name)
        if ($name !== '.' && $name !== '..')
            remove("$path/$name");
    rmdir($path);
}

/** A free port on this computer. */
function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    return (int)substr((string)$name, strrpos((string)$name, ':') + 1);
}

/**
 * Starts the app like phpxe-desktop: the router, its env, the manifest's env with {data} = $data. $code = the folder or
 * phar://…/app.phar the code runs from; $cwd = the app's own folder (the docroot for a packed app).
 *
 * @return array{process: resource, port: int, log: string}
 */
function start(string $code, string $cwd, string $data, string $token): array
{
    global $router, $library, $app;
    $manifest = json_decode((string)file_get_contents("$app/phpxe-desktop.json"), true);
    $env = getenv();
    foreach ($manifest['env'] as $name => $value)
        $env[$name] = strtr($value, ['{data}' => $data, '{hash}' => 'test-' . md5($code)]);
    foreach ($manifest['folders'] as $folder)
        @mkdir(strtr($folder, ['{data}' => $data]), 0775, true);
    $port = freePort();
    $env += ['XEPRESS_DESKTOP_OWNER' => 'Sam Writer'];
    $env['XEPRESS_DESKTOP_OWNER'] = 'Sam Writer';
    $env['PHPXE_DESKTOP'] = '1';
    $env['PHPXE_TOKEN'] = $token;
    $env['PHPXE_LIB'] = $library;
    $env['PHPXE_DOCROOT'] = "$code/public";
    $env['PHPXE_ENTRY'] = "$code/public/index.php";
    $env['PHPXE_MOUNTS'] = json_encode(['/uploads' => "$data/uploads"]);
    $log = "$data/server.log";
    $docroot = str_starts_with($code, 'phar://') ? $cwd : "$code/public";
    $process = proc_open([PHP_BINARY, '-d', 'phar.readonly=1', '-S', "127.0.0.1:$port", '-t', $docroot, $router], [0 => ['file', '/dev/null', 'r'],
        1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, $cwd, $env);
    for ($i = 0; $i < 100; $i++)
    {
        $socket = @stream_socket_client("tcp://127.0.0.1:$port", $errno, $error, 0.1);
        if ($socket !== false)
        {
            fclose($socket);
            break;
        }
        usleep(50000);
    }
    return ['process' => $process, 'port' => $port, 'log' => $log];
}

function stop(array $server): void
{
    proc_terminate($server['process']);
    proc_close($server['process']);
}

/** One request; $jar keeps the cookies. @return array{status: int, headers: array<string, string>, body: string} */
function request(array $server, string $method, string $path, array &$jar, array $form = []): array
{
    $headers = ['Host: 127.0.0.1:' . $server['port']];
    if ($jar !== [])
        $headers[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    $options = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 120];
    if ($method === 'POST')
    {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = http_build_query($form);
    }
    $options['header'] = implode("\r\n", $headers);
    $body = @file_get_contents('http://127.0.0.1:' . $server['port'] . $path, false, stream_context_create(['http' => $options]));
    $status = 0;
    $found = [];
    foreach ($http_response_header ?? [] as $line)
    {
        if (preg_match('#^HTTP/\S+ (\d+)#', $line, $m))
            $status = (int)$m[1];
        elseif (str_contains($line, ':'))
        {
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $found[strtolower($name)] = $value;
            if (strtolower($name) === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', $value, $m))
                $jar[$m[1]] = $m[2];
        }
    }
    return ['status' => $status, 'headers' => $found, 'body' => (string)$body];
}

/** The journal as a person meets it, on a server started by start(). */
function journalChecks(array $server, string $token, string $label): void
{
    echo "$label\n";
    $jar = [];
    check(request($server, 'GET', '/', $jar)['status'] === 403, "$label: a request without the run's token is refused");
    $first = request($server, 'GET', "/?__phpxe=$token", $jar);
    check($first['status'] === 303 && isset($jar['phpxe_token']), "$label: the token becomes a cookie");

    $home = request($server, 'GET', '/', $jar);
    check($home['status'] === 200, "$label: the home page answers 200 (got {$home['status']}): " . substr(strip_tags($home['body']), 0, 300)
        . ' / log: ' . substr((string)@file_get_contents($server['log']), -600));
    $html = $home['body'];
    check(str_contains($html, 'Kept on this computer'), "$label: the journal's tagline");
    check(preg_match('#href="[^"]*(/theme/journal/[a-z0-9]+/theme\.css)"#', $html, $css) === 1, "$label: drawn with the journal theme");
    check(str_contains($html, 'data-window="new-entry"'), "$label: New entry opens a window");
    check(str_contains($html, 'Welcome to your journal'), "$label: the welcome entry");
    foreach (['Days', 'Ideas', 'Lists'] as $notebook)
        check(str_contains($html, ">$notebook<"), "$label: the $notebook notebook");
    check(str_contains($html, 'assets/windows.js'), "$label: windows.js on site pages");

    check(preg_match('#href="([^"]*/article/welcome[^"]*)"#', $html, $m) === 1, "$label: a link to the welcome entry");
    $path = preg_replace('#^https?://[^/]+#', '', html_entity_decode($m[1] ?? '/article/welcome'));
    $entry = request($server, 'GET', $path, $jar);
    check($entry['status'] === 200 && str_contains($entry['body'], 'data-window="edit-article-'), "$label: the entry page has Edit in a window");

    $admin = request($server, 'GET', '/admin', $jar);
    check($admin['status'] === 200 && str_contains($admin['body'], 'Sam Writer'), "$label: the owner is signed in without a password");
    check(str_contains($admin['body'], 'App lock'), "$label: the App lock screen is in the menu");
    $editor = request($server, 'GET', '/admin/articles/new', $jar);
    check($editor['status'] === 200 && str_contains($editor['body'], 'data-xp-item'), "$label: the editor opens");
    check(request($server, 'GET', '/signin', $jar)['status'] === 303, "$label: the sign-in page steps aside");
    $js = request($server, 'GET', '/assets/windows.js', $jar);
    check(str_contains($js['body'], 'xepress.saved'), "$label: windows.js is served ({$js['status']}: " . substr($js['body'], 0, 200) . ')');
    check(str_contains(request($server, 'GET', $css[1] ?? '/theme/journal/x/theme.css', $jar)['body'], '--line'), "$label: the theme's CSS is served");
}

// Unpacked: the prepared app/ folder as phpxe-desktop run serves it.
$data = "$temp/unpacked";
mkdir($data);
$server = start($app, $app, $data, 'run-one');
journalChecks($server, 'run-one', 'Unpacked');
stop($server);
$started = is_file("$data/storage/config.php") ? (require "$data/storage/config.php") : [];
check(($started['desktop'] ?? false) === true && ($started['updates'] ?? null) === false, 'The first start wrote a desktop configuration');
check(!is_dir("$app/storage") || glob("$app/storage/*.sqlite") === [], 'Nothing was written into the code folder');

// The second start (a new run) keeps the journal.
$server = start($app, $app, $data, 'run-two');
$jar = [];
request($server, 'GET', '/?__phpxe=run-two', $jar);
check(substr_count(request($server, 'GET', '/', $jar)['body'], 'Welcome to your journal') >= 1, 'A second run opens the same journal');
stop($server);

// Packed like a release: everything but the manifest and the icon in app.phar (phpxe-desktop's protect.php).
if (getenv('XE_JOURNAL_SKIP_PACKED') !== '1')
{
    $stage = "$temp/packed";
    $manifest = json_decode((string)file_get_contents("$app/phpxe-desktop.json"), true);
    stage($app, "$stage/app", $manifest['build']['exclude'] ?? []);
    $protect = "$desktop/launcher/assets/protect.php";
    exec(escapeshellarg(PHP_BINARY) . ' -d phar.readonly=0 ' . escapeshellarg($protect) . ' ' . escapeshellarg("$stage/app") . ' 0 '
        . escapeshellarg("$stage/app/app.phar") . ' phpxe-desktop.json icon.png 2>&1', $output, $code);
    check($code === 0 && is_file("$stage/app/app.phar"), 'Packed the app: ' . implode(' ', $output));
    chmod("$stage/app", 0555);   // like an installed app: nothing may be written beside the phar either
    $data = "$temp/packed-data";
    mkdir($data);
    $server = start('phar://' . "$stage/app/app.phar", "$stage/app", $data, 'run-packed');
    journalChecks($server, 'run-packed', 'Packed');
    stop($server);
    chmod("$stage/app", 0755);
}

/**
 * phpxe-desktop's build.exclude rules (package.rs `excluded`): "x/" = folders only; a pattern with a "/" is a path from
 * the root ("/*.md" = .md files at the top), else a name anywhere. A folder that matches takes everything inside.
 */
function excluded(string $rel, bool $isDir, string $pattern): bool
{
    $dirOnly = str_ends_with($pattern, '/');
    $pattern = rtrim($pattern, '/');
    $anchored = str_contains($pattern, '/');
    $pattern = ltrim($pattern, '/');
    $parts = explode('/', $rel);
    foreach ($parts as $i => $part)
    {
        if ($dirOnly && $i === count($parts) - 1 && !$isDir)
            continue;
        if ($anchored ? fnmatch($pattern, implode('/', array_slice($parts, 0, $i + 1)), FNM_PATHNAME) : fnmatch($pattern, $part))
            return true;
    }
    return false;
}

/** A copy of $from without what the manifest's build.exclude leaves out. */
function stage(string $from, string $to, array $exclude, string $relative = ''): void
{
    @mkdir($to, 0755, true);
    foreach (scandir($from) ?: [] as $name)
    {
        if ($name === '.' || $name === '..' || $name === '.git')
            continue;
        $path = "$from/$name";
        $rel = ltrim("$relative/$name", '/');
        foreach ($exclude as $pattern)
            if (excluded($rel, is_dir($path), $pattern))
                continue 2;
        if (is_dir($path) && !is_link($path))
            stage($path, "$to/$name", $exclude, $rel);
        else
            copy($path, "$to/$name");
    }
}

// The scripts stay clean.
exec('command -v shellcheck', $found, $missing);
if ($missing === 0)
{
    exec('shellcheck ' . implode(' ', array_map('escapeshellarg', glob("$root/bin/*"))) . ' 2>&1', $lint, $code);
    check($code === 0, 'shellcheck: ' . implode("\n", $lint));
}

echo $failures === 0 ? "OK ($checks checks)\n" : "$failures of $checks checks failed\n";
exit($failures === 0 ? 0 : 1);
