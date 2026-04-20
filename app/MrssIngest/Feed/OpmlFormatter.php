<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

use MrssIngest\Model\FeedItem;

/**
 * OPML 2.0 outline — useful as a flat link list / subscription-oriented export.
 */
final class OpmlFormatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'text/xml; charset=UTF-8';
    }

    /**
     * @param list<FeedItem> $items
     */
    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $out .= '<opml version="2.0">' . "\n";
        $out .= '  <head>' . "\n";
        $out .= '    <title>' . $this->e($feedTitle) . '</title>' . "\n";
        if ($feedDescription !== '') {
            $out .= '    <description>' . $this->e($feedDescription) . '</description>' . "\n";
        }
        $out .= '    <dateCreated>' . gmdate(\DateTimeInterface::ATOM) . '</dateCreated>' . "\n";
        $out .= '  </head>' . "\n";
        $out .= '  <body>' . "\n";

        foreach ($items as $item) {
            $out .= '    <outline type="link" text="' . $this->e($item->title) . '" htmlUrl="' . $this->e($item->link) . '" url="' . $this->e($item->link) . '"/>' . "\n";
        }

        $out .= '  </body>' . "\n";
        $out .= '</opml>';

        return $out;
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
