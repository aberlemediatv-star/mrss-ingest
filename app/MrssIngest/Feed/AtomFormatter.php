<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

/** Atom 1.0 with media links as link rel="enclosure". */
final class AtomFormatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'application/atom+xml; charset=UTF-8';
    }

    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $updated = new \DateTimeImmutable('now');
        if ($items !== [] && $items[0]->publishedAt !== null) {
            $updated = $items[0]->publishedAt;
        }

        $id = $feedLink ?: 'urn:mrss-ingest:feed';

        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $out .= '<feed xmlns="http://www.w3.org/2005/Atom">'."\n";
        $out .= '  <title>'.$this->e($feedTitle).'</title>'."\n";
        $out .= '  <link href="'.$this->e($feedLink).'" rel="alternate"/>'."\n";
        $out .= '  <updated>'.$updated->format(\DateTimeInterface::ATOM).'</updated>'."\n";
        $out .= '  <id>'.$this->e($id).'</id>'."\n";
        $out .= '  <subtitle>'.$this->e($feedDescription).'</subtitle>'."\n";

        foreach ($items as $item) {
            $out .= "  <entry>\n";
            $out .= '    <title>'.$this->e($item->title)."</title>\n";
            $out .= '    <link href="'.$this->e($item->link)."\"/>\n";
            if ($item->mediaUrl !== null) {
                $type = $item->mediaType ?? 'video/mp4';
                $out .= '    <link href="'.$this->e($item->mediaUrl).'" rel="enclosure" type="'.$this->e($type)."\"/>\n";
            }
            $out .= '    <id>'.$this->e($item->id)."</id>\n";
            $pub = $item->publishedAt ?? new \DateTimeImmutable('now');
            $out .= '    <updated>'.$pub->format(\DateTimeInterface::ATOM)."</updated>\n";
            if ($item->description !== null && $item->description !== '') {
                $out .= '    <summary type="html"><![CDATA['.$this->cdata($item->description)."]]></summary>\n";
            }
            $out .= "  </entry>\n";
        }

        $out .= '</feed>';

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
