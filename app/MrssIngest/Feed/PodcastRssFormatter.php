<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

use MrssIngest\Model\FeedItem;

/**
 * RSS 2.0 with iTunes podcast namespace (Apple Podcasts and compatible apps).
 */
final class PodcastRssFormatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'application/rss+xml; charset=UTF-8';
    }

    /**
     * @param  list<FeedItem>  $items
     */
    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $channelImage = null;
        foreach ($items as $item) {
            if ($item->thumbnailUrl !== null && $item->thumbnailUrl !== '') {
                $channelImage = $item->thumbnailUrl;
                break;
            }
        }

        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $out .= '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/">'."\n";
        $out .= '  <channel>'."\n";
        $out .= '    <title>'.$this->e($feedTitle).'</title>'."\n";
        $out .= '    <link>'.$this->e($feedLink).'</link>'."\n";
        $out .= '    <description>'.$this->e($feedDescription).'</description>'."\n";
        $out .= '    <atom:link href="'.$this->e($feedLink).'" rel="self" type="application/rss+xml"/>'."\n";
        $loc = (string) config('app.locale', 'en');
        $rssLang = str_contains($loc, '_') ? strtolower(str_replace('_', '-', $loc)) : $loc;
        $out .= '    <language>'.$this->e($rssLang).'</language>'."\n";
        if ($channelImage !== null) {
            $out .= '    <itunes:image href="'.$this->e($channelImage).'"/>'."\n";
        }
        $out .= '    <itunes:explicit>no</itunes:explicit>'."\n";

        foreach ($items as $item) {
            $out .= $this->itemXml($item);
        }

        $out .= "  </channel>\n</rss>";

        return $out;
    }

    private function itemXml(FeedItem $item): string
    {
        $lines = [];
        $lines[] = '    <item>';
        $lines[] = '      <guid isPermaLink="true">'.$this->e($item->link).'</guid>';
        $lines[] = '      <title>'.$this->e($item->title).'</title>';
        if ($item->description !== null && $item->description !== '') {
            $lines[] = '      <description><![CDATA['.$this->cdata($item->description).']]></description>';
            $lines[] = '      <content:encoded><![CDATA['.$this->cdata($item->description).']]></content:encoded>';
        }
        if ($item->publishedAt !== null) {
            $lines[] = '      <pubDate>'.$item->publishedAt->format(\DateTimeInterface::RSS).'</pubDate>';
        }
        if ($item->thumbnailUrl !== null && $item->thumbnailUrl !== '') {
            $lines[] = '      <itunes:image href="'.$this->e($item->thumbnailUrl).'"/>';
        }
        if ($item->durationSeconds !== null && $item->durationSeconds > 0) {
            $lines[] = '      <itunes:duration>'.$this->e($this->formatItunesDuration($item->durationSeconds)).'</itunes:duration>';
        }
        if ($item->mediaUrl !== null && $item->mediaUrl !== '') {
            $type = $item->mediaType ?? 'video/mp4';
            $lines[] = '      <enclosure url="'.$this->e($item->mediaUrl).'" length="0" type="'.$this->e($type).'"/>';
        }
        $lines[] = '    </item>';

        return implode("\n", $lines)."\n";
    }

    private function formatItunesDuration(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;
        if ($h > 0) {
            return sprintf('%d:%02d:%02d', $h, $m, $s);
        }

        return sprintf('%d:%02d', $m, $s);
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function cdata(string $s): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', $s);
    }
}
