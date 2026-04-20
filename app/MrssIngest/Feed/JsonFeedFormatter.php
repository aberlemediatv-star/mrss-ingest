<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

use MrssIngest\Model\FeedItem;

/**
 * JSON Feed 1.1 — https://jsonfeed.org/version/1.1
 */
final class JsonFeedFormatter implements FeedFormatterInterface
{
    public function contentType(): string
    {
        return 'application/feed+json; charset=UTF-8';
    }

    /**
     * @param list<FeedItem> $items
     */
    public function format(string $feedTitle, string $feedLink, string $feedDescription, array $items): string
    {
        $payload = [
            'version' => 'https://jsonfeed.org/version/1.1',
            'title' => $feedTitle,
            'description' => $feedDescription,
            'home_page_url' => $feedLink,
            'feed_url' => $feedLink,
            'items' => array_map(fn (FeedItem $item) => $this->itemToArray($item), $items),
        ];

        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    private function itemToArray(FeedItem $item): array
    {
        $row = [
            'id' => $item->id !== '' ? $item->id : $item->link,
            'url' => $item->link,
            'title' => $item->title,
        ];

        if ($item->description !== null && $item->description !== '') {
            $row['content_html'] = $item->description;
        }

        if ($item->publishedAt !== null) {
            $row['date_published'] = $item->publishedAt->format(\DateTimeInterface::ATOM);
        }

        if ($item->thumbnailUrl !== null && $item->thumbnailUrl !== '') {
            $row['image'] = $item->thumbnailUrl;
        }

        if ($item->mediaUrl !== null && $item->mediaUrl !== '') {
            $attachment = [
                'url' => $item->mediaUrl,
                'mime_type' => $item->mediaType ?? 'video/mp4',
            ];
            if ($item->durationSeconds !== null && $item->durationSeconds > 0) {
                $attachment['duration_in_seconds'] = $item->durationSeconds;
            }
            $row['attachments'] = [$attachment];
        }

        return $row;
    }
}
