<?php
declare(strict_types=1);

namespace VazinCMS;

final class OEmbedService
{
    /**
     * Render privacy-enhanced, responsive, XSS-safe media embeds for YouTube, Aparat, Vimeo, or HTML5 video/audio.
     */
    public static function render(string $url, string $caption = ''): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, '//') || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '';
        }
        $isHttps = filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1;
        $isLocal = str_starts_with($url, '/uploads/');
        if (!$isHttps && !$isLocal) {
            return '';
        }

        $escCap = $caption !== '' ? '<figcaption>' . htmlspecialchars($caption, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</figcaption>' : '';

        // Direct HTML5 Video (.mp4 / .webm)
        if (preg_match('#\.(mp4|webm)(\?.*)?$#i', $url) === 1) {
            $safe = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<figure class="cms-video-embed"><video controls preload="metadata" src="' . $safe . '"></video>' . $escCap . '</figure>';
        }

        // Direct HTML5 Audio (.mp3 / .ogg / .wav)
        if (preg_match('#\.(mp3|ogg|wav)(\?.*)?$#i', $url) === 1) {
            $safe = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<figure class="cms-audio-embed"><audio controls preload="metadata" src="' . $safe . '"></audio>' . $escCap . '</figure>';
        }

        // YouTube (converts to youtube-nocookie.com)
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([A-Za-z0-9_-]{11})#', $url, $m) === 1) {
            $vid = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<figure class="cms-video-embed"><div class="cms-embed-ratio"><iframe src="https://www.youtube-nocookie.com/embed/' . $vid . '" title="YouTube Video" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe></div>' . $escCap . '</figure>';
        }

        // Aparat (Iranian video platform)
        if (preg_match('#aparat\.com/(?:v/|video/video/embed/videohash/)([A-Za-z0-9]{4,16})#i', $url, $m) === 1) {
            $hash = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<figure class="cms-video-embed"><div class="cms-embed-ratio"><iframe src="https://www.aparat.com/video/video/embed/videohash/' . $hash . '/vt/frame" title="Aparat Video" loading="lazy" allowfullscreen></iframe></div>' . $escCap . '</figure>';
        }

        // Vimeo
        if (preg_match('#vimeo\.com/(?:video/)?([0-9]{6,12})#', $url, $m) === 1) {
            $vid = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return '<figure class="cms-video-embed"><div class="cms-embed-ratio"><iframe src="https://player.vimeo.com/video/' . $vid . '" title="Vimeo Video" loading="lazy" allowfullscreen></iframe></div>' . $escCap . '</figure>';
        }

        $safe = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<p class="cms-embed"><a href="' . $safe . '" rel="noopener noreferrer" target="_blank">' . $safe . '</a></p>';
    }
}
