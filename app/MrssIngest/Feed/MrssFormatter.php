<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

use MrssIngest\Model\FeedItem;

/**
 * Media RSS 2.0 (MRSS) — https://www.rssboard.org/media-rss
 */
final class MrssFormatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'application/rss+xml; charset=UTF-8';
    }

    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $out .= '<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/">'."\n";
        $out .= '  <channel>'."\n";
        $out .= '    <title>'.$this->e($feedTitle).'</title>'."\n";
        $out .= '    <link>'.$this->e($feedLink).'</link>'."\n";
        $out .= '    <description>'.$this->e($feedDescription).'</description>'."\n";
        $out .= '    <atom:link href="'.$this->e($feedLink).'" rel="self" type="application/rss+xml"/>'."\n";

        foreach ($items as $item) {
            $out .= $this->itemXml($item);
        }

        $out .= '  </channel>'."\n";
        $out .= '</rss>';

        return $out;
    }

    private function itemXml(FeedItem $item): string
    {
        $lines = [];
        $lines[] = '    <item>';
        $lines[] = '      <guid isPermaLink="true">'.$this->e($item->link).'</guid>';
        $lines[] = '      <title>'.$this->e($item->title).'</title>';
        $lines[] = '      <link>'.$this->e($item->link).'</link>';
        if ($item->description !== null && $item->description !== '') {
            $lines[] = '      <description><![CDATA['.$this->cdata($item->description).']]></description>';
            $lines[] = '      <content:encoded><![CDATA['.$this->cdata($item->description).']]></content:encoded>';
        }
        if ($item->publishedAt !== null) {
            $lines[] = '      <pubDate>'.$item->publishedAt->format(\DateTimeInterface::RSS).'</pubDate>';
        }

        if ($item->mediaUrl !== null) {
            $type = $item->mediaType ?? 'video/mp4';
            $lines[] = '      <enclosure url="'.$this->e($item->mediaUrl).'" type="'.$this->e($type).'"'.($item->durationSeconds !== null ? ' length="'.(string) $item->durationSeconds.'"' : '').'/>';
            $lines[] = '      <media:content url="'.$this->e($item->mediaUrl).'" type="'.$this->e($type).'" medium="video">';
            if ($item->durationSeconds !== null) {
                $lines[] = '        <media:duration>'.(string) $item->durationSeconds.'</media:duration>';
            }
            $lines[] = '      </media:content>';
        }

        if ($item->thumbnailUrl !== null) {
            $lines[] = '      <media:thumbnail url="'.$this->e($item->thumbnailUrl).'"/>';
        }

        if ($item->tmdb !== null) {
            $t = $item->tmdb;
            if (! empty($t['overview'])) {
                $lines[] = '      <media:description type="plain">'.$this->e((string) $t['overview']).'</media:description>';
            }
            if (isset($t['vote_average'])) {
                $lines[] = '      <media:rating scheme="tmdb">'.$this->e((string) $t['vote_average']).'</media:rating>';
            }
            if (isset($t['credits'])) {
                foreach ((array) $t['credits'] as $credit) {
                    $lines[] = '      <media:credit role="'.$this->e((string) ($credit['role'] ?? 'creator')).'">'.$this->e((string) ($credit['name'] ?? '')).'</media:credit>';
                }
            }
            if (isset($t['genres']) && is_array($t['genres'])) {
                foreach ($t['genres'] as $g) {
                    $name = is_array($g) ? ($g['name'] ?? '') : (string) $g;
                    if ($name !== '') {
                        $lines[] = '      <media:keywords>'.$this->e($name).'</media:keywords>';
                    }
                }
            }
        }

        $lines[] = '    </item>';

        return implode("\n", $lines)."\n";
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
