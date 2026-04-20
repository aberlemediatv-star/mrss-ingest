<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

/** Standard RSS 2.0 with enclosure for media. */
final class Rss2Formatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'application/rss+xml; charset=UTF-8';
    }

    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $out .= '<rss version="2.0">'."\n";
        $out .= '  <channel>'."\n";
        $out .= '    <title>'.$this->e($feedTitle).'</title>'."\n";
        $out .= '    <link>'.$this->e($feedLink).'</link>'."\n";
        $out .= '    <description>'.$this->e($feedDescription).'</description>'."\n";

        foreach ($items as $item) {
            $out .= "    <item>\n";
            $out .= '      <guid isPermaLink="true">'.$this->e($item->link)."</guid>\n";
            $out .= '      <title>'.$this->e($item->title)."</title>\n";
            $out .= '      <link>'.$this->e($item->link)."</link>\n";
            if ($item->description !== null && $item->description !== '') {
                $out .= '      <description><![CDATA['.$this->cdata($item->description)."]]></description>\n";
            }
            if ($item->publishedAt !== null) {
                $out .= '      <pubDate>'.$item->publishedAt->format(\DateTimeInterface::RSS)."</pubDate>\n";
            }
            if ($item->mediaUrl !== null) {
                $type = $item->mediaType ?? 'video/mp4';
                $out .= '      <enclosure url="'.$this->e($item->mediaUrl).'" type="'.$this->e($type)."\"/>\n";
            }
            $out .= "    </item>\n";
        }

        $out .= "  </channel>\n</rss>";

        return $out;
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
