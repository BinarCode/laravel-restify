<?php

namespace Binaryk\LaravelRestify\Events;

use Binaryk\LaravelRestify\Filters\AdvancedFiltersCollection;
use Binaryk\LaravelRestify\Repositories\Repository;

class AdvancedFiltersApplied
{
    /**
     * @param  AdvancedFiltersCollection<array-key, mixed>  $advancedFiltersCollection
     * @param  array<array-key, mixed>  $rawFilters
     */
    public function __construct(
        public Repository $repository,
        public AdvancedFiltersCollection $advancedFiltersCollection,
        public array $rawFilters = [],
    ) {}
}
