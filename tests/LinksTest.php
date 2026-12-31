<?php
// Usage: php tests/LinksTest.php
require_once __DIR__ . '/../lib/links.php';

function Check($Expected, $Actual, $Label)
{
        if ($Expected !== $Actual)
        {
                fwrite(STDERR, 'FAILED: ' . $Label . ' (got ' . var_export($Actual, TRUE) . ')' . PHP_EOL);
                exit(1);
        }
}

$Page = 'https://example.com/dir/page';

Check('https://example.com/a.png', ExtractPreviewImageAddress('<meta property="og:image" content="/a.png">', $Page), 'root-relative');
Check('https://example.com/dir/a.png', ExtractPreviewImageAddress("<meta content='a.png' property='og:image' />", $Page), 'relative, content first');
Check('https://cdn.example.org/a.png?x=1&y=2', ExtractPreviewImageAddress('<meta property="og:image" content="//cdn.example.org/a.png?x=1&amp;y=2">', $Page), 'protocol-relative');
Check(NULL, ExtractPreviewImageAddress('<meta property="og:image" content="file:///etc/passwd">', $Page), 'other scheme');
Check(NULL, ExtractPreviewImageAddress('<meta property="og:image:width" content="300">', $Page), 'no image');
Check('https://example.com/i.png', ExtractPreviewImageAddress('<link rel="icon" href="/f.png"><link rel="apple-touch-icon" href="/i.png" />', $Page), 'touch icon');
Check('https://example.com/a.png', ExtractPreviewImageAddress('<link rel="apple-touch-icon" href="/i.png"><meta property="og:image" content="/a.png">', $Page), 'og:image first');

putenv('SITEIMAGEPERSO_LINKS=One=https://example.com/;Bad=javascript:alert(1);nothing');
Check(array(array('label' => 'One', 'url' => 'https://example.com/')), GetExternalGalleryLinks(), 'link list');

echo 'LinksTest: OK' . PHP_EOL;
