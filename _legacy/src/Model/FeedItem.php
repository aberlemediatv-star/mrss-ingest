<?php

declare(strict_types=1);

namespace MrssIngest\Model;

final class FeedItem
{
    public function __construct(
        public string $id,
        public string $title,
        public string $link,
        public ?string $description = null,
        public ?\DateTimeImmutable $publishedAt = null,
        public ?string $mediaUrl = null,
        public ?string $mediaType = null,
        public ?string $thumbnailUrl = null,
        public ?int $durationSeconds = null,
        /** @var array<string, mixed>|null TMDB payload when enriched */
        public ?array $tmdb = null,
    ) {
    }
}
