<?php

require dirname(__DIR__, 4) . '/core/libs/Autoload.php';
require dirname(__DIR__, 4) . '/core/vendor/autoload.php';

function f3()
{
    return new class {
        public function get($key)
        {
            if ($key !== 'author_thn') {
                throw new RuntimeException('Unexpected thumbnail configuration key.');
            }

            return [400, 300];
        }
    };
}

set_error_handler(function ($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

foreach ([null, ''] as $path) {
    foreach (['author', 'sm'] as $type) {
        if (\F3CMS\Outfit::thumbnail($path, $type) !== '') {
            throw new RuntimeException('An empty image must not produce a thumbnail path.');
        }
    }
}

if (\F3CMS\Outfit::thumbnail('/image/author.jpg', 'author') !== '/image/author_400x300.jpg'
    || \F3CMS\Outfit::thumbnail('/image/author.jpg', 'sm') !== '/image/author_sm.jpg') {
    throw new RuntimeException('A valid image thumbnail path changed.');
}

$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader(dirname(__DIR__, 4) . '/core/theme/default'));
$twig->addFilter(new \Twig\TwigFilter('thumbnail', [\F3CMS\Outfit::class, 'thumbnail']));
$twig->addFilter(new \Twig\TwigFilter('repathImg', [\F3CMS\Outfit::class, 'repathImg']));

foreach (['' => false, '/image/author.jpg' => true] as $cover => $hasImage) {
    $html = $twig->render('press/partial/author.twig', [
        'authors' => [['cover' => $cover, 'title' => 'Author', 'slug' => 'author', 'jobtitle' => '', 'summary' => '']],
        'lang' => 'tw',
    ]);
    if ((strpos($html, 'class="author-avatar"') !== false) !== $hasImage
        || ($hasImage && strpos($html, '/image/author_400x300.jpg') === false)) {
        throw new RuntimeException('Author image rendering does not match the cover.');
    }
}

echo "Thumbnail paths and author image rendering passed.\n";
