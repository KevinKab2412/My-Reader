<?php

namespace App\Console\Commands;

use App\Jobs\RefreshFeed;
use App\Models\Feed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('feeds:refresh')]
#[Description('Queue a refresh of every subscribed feed')]
class RefreshFeeds extends Command
{
    public function handle(): void
    {
        Feed::query()->each(fn (Feed $feed) => RefreshFeed::dispatch($feed));

        $this->info('Queued '.Feed::query()->count().' feeds.');
    }
}
