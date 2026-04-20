<?php

namespace App\Console\Commands;

use App\Models\FeedChannel;
use App\Models\FtpDestination;
use App\Services\FtpDeliveryService;
use Illuminate\Console\Command;

class DeliverFeedToFtpCommand extends Command
{
    protected $signature = 'mrss:deliver-ftp
                            {channel : Feed-Slug oder numerische ID}
                            {destination : ID des FTP-Ziels}';

    protected $description = 'FTP-Export für jeden Ausgabe-Feed (YouTube, Drive, GCS, Dropbox, Vimeo): MRSS, Manifest, Thumbnails; bei direkten Medien-URLs optional Datei nach media/.';

    public function handle(FtpDeliveryService $delivery): int
    {
        $channelArg = (string) $this->argument('channel');
        $channel = FeedChannel::query()->where('slug', $channelArg)->first();
        if ($channel === null && ctype_digit($channelArg)) {
            $channel = FeedChannel::query()->find((int) $channelArg);
        }

        if ($channel === null) {
            $this->error('Ausgabe-Feed nicht gefunden.');

            return self::FAILURE;
        }

        $dest = FtpDestination::query()->find($this->argument('destination'));
        if ($dest === null) {
            $this->error('FTP-Ziel nicht gefunden.');

            return self::FAILURE;
        }

        $channel->load('credentialAccount');

        $this->info('Lieferung nach '.$dest->host.' …');

        try {
            $result = $delivery->deliver($channel, $dest);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Hochgeladen: '.count($result['uploaded']).' Dateien.');
        foreach ($result['skipped'] as $s) {
            $this->warn('Übersprungen: '.$s);
        }
        foreach ($result['errors'] as $e) {
            $this->error($e);
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
