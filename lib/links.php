<?php
/*
 * Preview image of the external gallery links (SITEIMAGEPERSO_LINKS).
 *
 * The background processor reads the "og:image" announced by the linked page,
 * the one messaging apps show, or else its "apple-touch-icon", and keeps a
 * copy in the cache. Without either, the card stays blank.
 */

require_once __DIR__ . '/media.php';

define('LINK_IMAGE_REFRESH_SECONDS', 86400);
define('LINK_IMAGE_RETRY_SECONDS', 3600);
define('LINK_DOWNLOAD_MAX_BYTES', 5242880);
define('LINK_USER_AGENT', 'galleryPerso-link-preview');
define('LINK_IMAGE_TYPES', array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'));

// Path of the cached files of a link, without extension, relative to the cache
function GetLinkImageName($Url)
{
        return '_links/' . sha1($Url);
}

// Address of the cached preview image of a link, or NULL
function FindLinkImage($Url)
{
        foreach (LINK_IMAGE_TYPES as $Extension)
        {
                $Name = GetLinkImageName($Url) . '.' . $Extension;

                if (is_file(GetMediaCacheDirectory() . '/' . $Name))
                {
                        return GetMediaCacheUrl() . '/' . $Name;
                }
        }

        return NULL;
}

// "img/a.png" seen on "https://host/dir/page" -> "https://host/dir/img/a.png"
function ResolveLinkAddress($PageUrl, $Address)
{
        if (preg_match('#^https?://#i', $Address) === 1)
        {
                return $Address;
        }

        $Page = parse_url($PageUrl);

        // Any other scheme ("data:", "file:"...) is refused
        if (($Address === '') || (preg_match('#^[a-z][a-z0-9+.-]*:#i', $Address) === 1) || (isset($Page['scheme'], $Page['host']) === FALSE))
        {
                return NULL;
        }

        if (strpos($Address, '//') === 0)
        {
                return $Page['scheme'] . ':' . $Address;
        }

        $Root = $Page['scheme'] . '://' . $Page['host'] . (isset($Page['port']) ? ':' . $Page['port'] : '');

        if ($Address[0] === '/')
        {
                return $Root . $Address;
        }

        $Path = isset($Page['path']) ? $Page['path'] : '/';

        return $Root . substr($Path, 0, strrpos($Path, '/') + 1) . $Address;
}

// Address held by an attribute of the first tag matching the pattern, or NULL
function ExtractTagAddress($Html, $TagPattern, $Attribute, $PageUrl)
{
        preg_match_all('#<(?:meta|link)\s[^>]*>#i', $Html, $Tags);

        foreach ($Tags[0] as $Tag)
        {
                if (preg_match($TagPattern, $Tag) !== 1)
                {
                        continue;
                }

                if (preg_match('#\s' . $Attribute . '\s*=\s*(["\'])(.*?)\1#is', $Tag, $Matches) === 1)
                {
                        return ResolveLinkAddress($PageUrl, trim(html_entity_decode($Matches[2], ENT_QUOTES | ENT_HTML5)));
                }
        }

        return NULL;
}

// Address of the "og:image" of a page, else of its "apple-touch-icon", or NULL
function ExtractPreviewImageAddress($Html, $PageUrl)
{
        $Address = ExtractTagAddress($Html, '#^<meta\b.*\s(?:property|name)\s*=\s*["\']og:image["\']#is', 'content', $PageUrl);

        if ($Address !== NULL)
        {
                return $Address;
        }

        return ExtractTagAddress($Html, '#^<link\b.*\srel\s*=\s*["\']apple-touch-icon["\']#is', 'href', $PageUrl);
}

// busybox wget handles HTTPS without an extra PHP extension
function DownloadToFile($Url, $Path)
{
        $Output = '';
        $Errors = '';
        $ExitCode = RunMediaCommand(array('timeout', '30', 'wget', '-q', '-T', '10', '-U', LINK_USER_AGENT, '-O', $Path, $Url), $Output, $Errors);
        clearstatcache(TRUE, $Path);

        return ($ExitCode === 0) && is_file($Path) && (filesize($Path) <= LINK_DOWNLOAD_MAX_BYTES);
}

// Downloads the preview image of a link; the previous one is kept on failure
function FetchLinkImage($Url)
{
        $BasePath = GetMediaCacheDirectory() . '/' . GetLinkImageName($Url);
        $TemporaryPath = $BasePath . '.tmp';
        $ImageUrl = NULL;

        if (DownloadToFile($Url, $TemporaryPath))
        {
                $ImageUrl = ExtractPreviewImageAddress(file_get_contents($TemporaryPath), $Url);
        }

        $Type = FALSE;

        if (($ImageUrl !== NULL) && DownloadToFile($ImageUrl, $TemporaryPath))
        {
                $Information = @getimagesize($TemporaryPath);
                $Type = ($Information !== FALSE) ? $Information[2] : FALSE;
        }

        $Types = LINK_IMAGE_TYPES;

        if (($Type === FALSE) || (isset($Types[$Type]) === FALSE))
        {
                @unlink($TemporaryPath);
                return FALSE;
        }

        foreach ($Types as $Extension)
        {
                @unlink($BasePath . '.' . $Extension);
        }

        return rename($TemporaryPath, $BasePath . '.' . $Types[$Type]);
}

// Fetches the images that are due: once a day, or every hour after a failure
function RefreshLinkImages()
{
        $Messages = array();

        foreach (GetExternalGalleryLinks() as $Link)
        {
                $Marker = GetMediaCacheDirectory() . '/' . GetLinkImageName($Link['url']) . '.checked';

                if ((is_dir(dirname($Marker)) === FALSE) && (@mkdir(dirname($Marker), 0775, TRUE) === FALSE))
                {
                        return array('Unable to create ' . dirname($Marker));
                }

                clearstatcache(TRUE, $Marker);

                if (is_file($Marker))
                {
                        $Delay = (file_get_contents($Marker) === 'ok') ? LINK_IMAGE_REFRESH_SECONDS : LINK_IMAGE_RETRY_SECONDS;

                        if ((time() - filemtime($Marker)) < $Delay)
                        {
                                continue;
                        }
                }

                $Success = FetchLinkImage($Link['url']);
                file_put_contents($Marker, $Success ? 'ok' : 'failed');

                if ($Success === FALSE)
                {
                        $Messages[] = 'No preview image for ' . $Link['url'];
                }
        }

        return $Messages;
}
