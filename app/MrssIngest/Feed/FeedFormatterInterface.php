<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

use MrssIngest\Model\FeedItem;

interface FeedFormatterInterface
{
    /**
     * @param list<FeedItem> $items
     */
    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string;

    public function contentType(): string;
}
