<?php

declare(strict_types=1);

namespace MrssIngest\Source;

use MrssIngest\Model\FeedItem;

interface SourceInterface
{
    /**
     * @return list<FeedItem>
     */
    public function fetchItems(array $params): array;

    /** Human-readable feed title suggestion */
    public function defaultFeedTitle(array $params): string;
}
