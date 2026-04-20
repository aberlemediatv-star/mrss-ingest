<?php

declare(strict_types=1);

namespace MrssIngest\Feed;

final class FeedFormatterFactory
{
    public function create(string $type): FeedFormatterInterface
    {
        return match (strtolower($type)) {
            'mrss', 'media', 'mediarss' => new MrssFormatter(),
            'rss', 'rss2', 'rss20' => new Rss2Formatter(),
            'atom' => new AtomFormatter(),
            default => throw new \InvalidArgumentException('Unsupported format: ' . $type . ' (use mrss, rss2, atom)'),
        };
    }
}
