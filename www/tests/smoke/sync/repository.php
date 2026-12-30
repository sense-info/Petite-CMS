<?php

$root = sys_get_temp_dir() . '/f3cms-sync-' . bin2hex(random_bytes(8));
$source = $root . '/source repo';
$target = $root . '/target repo';
$script = dirname(__DIR__, 4) . '/bin/sync';

function putFixture($root, $path, $value)
{
    $file = $root . '/' . $path;
    if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0777, true)) {
        throw new RuntimeException('Cannot create fixture directory.');
    }
    if (file_put_contents($file, $value) === false) {
        throw new RuntimeException('Cannot write fixture.');
    }
}

function runSync($script, $args)
{
    $command = array_merge(['/bin/bash', $script], $args);
    exec(implode(' ', array_map('escapeshellarg', $command)) . ' 2>&1', $output, $status);
    return [$status, implode("\n", $output)];
}

function expect($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    foreach ([
        'core/bootstrap.php' => 'bootstrap',
        'core/cli_bootstrap.php' => 'cli',
        'core/libs/code.php' => 'SOURCE1',
        'core/libs/config.php' => 'source config',
        'core/libs/Config.inc.php' => 'source mixed-case config',
        'core/libs/setting.php' => 'source setting',
        'core/libs/options.YAML' => 'source yaml',
        'core/modules/Thing/config/db.php' => 'source database',
        'core/theme/page.twig' => 'theme',
        'core/tmpls/page.html' => 'template',
        'document/guide.md' => 'documentation',
        'document/schema/init.sql' => 'source shared schema',
        'document/schema/261230.sql' => 'source shared change',
        'www/_schema/tenant.sql' => 'source tenant change',
        'www/_schema/other.sql' => 'source other tenant',
        'README.md' => 'readme',
        'bin/up' => 'source script',
        'bin/local-script' => 'source local',
        'bin/sample_env' => 'source env',
        'bin/rsync-upload-sync.sh' => 'source host script',
        'bin/.env' => 'source secret',
    ] as $path => $value) {
        putFixture($source, $path, $value);
    }
    expect(copy($script, $source . '/bin/sync'), 'Cannot copy sync script to fixture.');

    foreach ([
        'core/libs/code.php' => 'TARGET1',
        'core/libs/config.php' => 'target config',
        'core/libs/Config.inc.php' => 'target mixed-case config',
        'core/libs/setting.php' => 'target setting',
        'core/libs/options.YAML' => 'target yaml',
        'core/config/config.php' => 'target core config',
        'www/site/config/site.config.php' => 'target site',
        'document/schema/init.sql' => 'target shared schema',
        'www/_schema/tenant.sql' => 'target tenant change',
        'bin/up' => 'target script',
        'bin/local-script' => 'target local',
        'bin/sample_env' => 'target env',
        'bin/rsync-upload-sync.sh' => 'target host script',
        '.env' => 'target secret',
        'extra.txt' => 'retain',
    ] as $path => $value) {
        putFixture($target, $path, $value);
    }
    touch($source . '/core/libs/code.php', 1700000000);
    touch($target . '/core/libs/code.php', 1700000000);

    $fixtureScript = $source . '/bin/sync';
    [$status, $output] = runSync($fixtureScript, ['--exclude', '/bin/local-script', $target]);
    expect($status === 0 && strpos($output, 'Preview only') !== false, 'Preview failed: ' . $output);
    expect(file_get_contents($target . '/bin/up') === 'target script', 'Preview changed a script.');
    expect(file_get_contents($target . '/core/libs/code.php') === 'TARGET1', 'Preview changed core code.');
    expect(file_get_contents($target . '/document/schema/init.sql') === 'target shared schema', 'Preview changed shared schema.');

    [$status, $output] = runSync($fixtureScript, ['--apply', '--exclude', '/bin/local-script', $target]);
    expect($status === 0, 'Sync failed: ' . $output);
    foreach ([
        'core/libs/code.php' => 'SOURCE1',
        'core/libs/config.php' => 'target config',
        'core/libs/Config.inc.php' => 'target mixed-case config',
        'core/libs/setting.php' => 'target setting',
        'core/libs/options.YAML' => 'target yaml',
        'core/config/config.php' => 'target core config',
        'www/site/config/site.config.php' => 'target site',
        'document/schema/init.sql' => 'source shared schema',
        'www/_schema/tenant.sql' => 'target tenant change',
        'bin/up' => 'source script',
        'bin/local-script' => 'target local',
        'bin/sample_env' => 'target env',
        'bin/rsync-upload-sync.sh' => 'target host script',
        '.env' => 'target secret',
        'extra.txt' => 'retain',
    ] as $path => $value) {
        expect(file_get_contents($target . '/' . $path) === $value, 'Unexpected contents: ' . $path);
    }
    expect(!file_exists($target . '/bin/.env'), 'Hidden setting was copied.');
    expect(!file_exists($target . '/core/modules/Thing/config/db.php'), 'Nested config was copied.');
    expect(!file_exists($target . '/www/_schema/other.sql'), 'Tenant SQL was copied.');
    expect(file_get_contents($target . '/document/schema/261230.sql') === 'source shared change', 'Shared schema change was not copied.');
    expect(file_get_contents($target . '/document/guide.md') === 'documentation', 'Documentation was not copied.');

    [$status] = runSync($fixtureScript, [$source]);
    expect($status !== 0, 'Source was accepted as target.');
    expect(symlink($root . '/external', $target . '/core/libs/link'), 'Cannot create symlink fixture.');
    [$status] = runSync($fixtureScript, ['--apply', $target]);
    expect($status !== 0 && is_link($target . '/core/libs/link'), 'Target symlink was not protected.');

    echo "Repository sync regression passed.\n";
} finally {
    if (is_dir($root)) {
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            if ($entry->isDir() && !$entry->isLink()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($root);
    }
}
