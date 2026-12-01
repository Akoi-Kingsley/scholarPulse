<?php

namespace App\Console\Commands;

use App\Models\CourseResource;
use App\Services\CourseResourceFetcherService;
use Illuminate\Console\Command;

class RefreshPdfResourcesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'resources:refresh-pdfs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Purge legacy borrow-only, unrelated, or non-direct PDF/YouTube course resources so courses re-fetch strictly relevant materials.';

    /**
     * Execute the console command.
     */
    public function handle(CourseResourceFetcherService $fetcher): int
    {
        $deleted = 0;

        CourseResource::query()->chunkById(200, function ($resources) use ($fetcher, &$deleted) {
            foreach ($resources as $resource) {
                if (! $fetcher->isCachedResourceValid($resource)) {
                    $resource->delete();
                    $deleted++;
                }
            }
        });

        $this->info("Cleared {$deleted} legacy, unrelated, or non-direct course resource(s). Strictly relevant PDFs and lectures will auto-fetch on next visit.");

        return self::SUCCESS;
    }
}
