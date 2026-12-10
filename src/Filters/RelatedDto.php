<?php

namespace Binaryk\LaravelRestify\Filters;

use Binaryk\LaravelRestify\Repositories\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Stringable;

class RelatedDto
{
    /** @var RelatedQueryCollection<array-key, RelatedQuery> */
    public RelatedQueryCollection $related;

    /** @var array<mixed> */
    public array $nested = [];

    /** @var array<int, string> */
    public array $resolvedRelationships = [];

    /** @var array<string, RelatedQuery> */
    public array $relatedArray = [];

    private bool $loaded = false;

    public string $rootKey = '';

    /**
     * @param  RelatedQueryCollection<array-key, RelatedQuery>|null  $related
     */
    public function __construct(
        ?RelatedQueryCollection $related = null,
    ) {
        $this->related = $related ?? RelatedQueryCollection::make([]);
    }

    public function hasRelated(): bool
    {
        return ! empty($this->related);
    }

    /**
     * Dot notation of the relationship. Could be a nested relation users.posts.tags
     */
    public function hasRelation(string $relation): bool
    {
        return (bool) $this->getRelatedQueryFor($relation);
    }

    /**
     * @return array<int, string>
     */
    public function getColumnsFor(string $relation): array
    {
        return $this->getRelatedQueryFor($relation)?->columns() ?: ['*'];
    }

    public function getRelatedQueryFor(string $relation): ?RelatedQuery
    {
        return collect($this->relatedArray)->first(fn ($object, $key) => str_contains($key, $relation));
    }

    /**
     * @return RelatedQueryCollection<array-key, RelatedQuery>|null
     */
    public function getNestedFor(string $relation): ?RelatedQueryCollection
    {
        return $this->getRelatedQueryFor($relation)?->nested;
    }

    public function resolved(string $relationship): self
    {
        $this->resolvedRelationships[] = $relationship;

        return $this;
    }

    public function isResolved(string $relationship): bool
    {
        return array_key_exists($relationship, $this->resolvedRelationships);
    }

    public function reset(): self
    {
        $this->loaded = false;

        $this->related = RelatedQueryCollection::make([]);

        $this->resolvedRelationships = [];

        $this->relatedArray = [];

        return $this;
    }

    private function searchInRelatedQuery(RelatedQuery $relatedQuery, string $relation): ?RelatedQuery
    {
        if ($relatedQuery->matchTree($relation)) {
            return $relatedQuery;
        }

        if ($relatedQuery->nested->count()) {
            return $relatedQuery->nested->first(fn (RelatedQuery $child) => $this->searchInRelatedQuery(
                $child,
                $relation
            ));
        }

        return null;
    }

    /**
     * @param  array<string>  $base
     * @return array<string>
     */
    private function makeTreeForChild(RelatedQuery $relatedQuery, array &$base = []): array
    {
        if (! $relatedQuery->nested->count()) {
            return [$relatedQuery->relation];
        }

        $relatedQuery->nested->each(function (RelatedQuery $child, $i) use (&$base, $relatedQuery) {
            $base[$i] = data_get($base, $i, $relatedQuery->relation).".$child->relation";

            if ($child->nested->count()) {
                $this->makeTreeForChild($child, $base);
            }
        });

        return $base;
    }

    /**
     * @return array<int, string>
     */
    public function makeTree(): array
    {
        return collect(array_keys($this->relatedArray))
            ->mapInto(Stringable::class)
            ->map(fn (Stringable $relation) => $relation->after('.'))
            ->unique()
            ->map(fn (Stringable $relation) => $relation->toString())
            ->all();
    }

    public function sync(Request $request, Repository $repository): self
    {
        $this->rootKey = $repository::uriKey();

        if ($this->loaded) {
            return $this;
        }

        if (empty($query = $this->query($request))) {
            $this->loaded();

            return $this;
        }

        $roots = str($query)->replace(' ', '')->explode(',');

        collect($roots)->each(function (string $related) use ($repository) {
            if (str_contains($related, '.')) {
                // users[id].comments[id] => users
                $relation = str(collect(str($related)->explode('.'))->first())->before('[');
            } else {
                // comments[id] => comments
                // comments => comments
                $relation = str($related)->before('[');
            }

            /**
             * @var RelatedQuery|null $relatedQuery
             */
            if ($relatedQuery = $this->related->firstWhere('relation', $relation)) {
                $parent = $relatedQuery;
            } else {
                $parent = RelatedQuery::fromToken(str($related)->before('.'))->parent($repository::uriKey());
                $this->relatedArray[$parent->tree] = clone $parent;
            }

            // Here it's like `comments[id]`
            if (! str_contains($related, '.')) {
                /**
                 * @var RelatedQuery|null $relatedQuery
                 */
                if ($relatedQuery = $this->related->firstWhere('relation', $relation)) {
                    $relatedQuery->nested->push($parent);
                } else {
                    $this->related->push($parent);
                }

                $this->loaded();

                return $this;
            }

            /**
             * @var RelatedQuery|null $relatedQuery
             */
            if (! $this->related->firstWhere('relation', $relation)) {
                $this->related->push($parent);
            }

            collect(str($related)->after('.')->explode('.'))->each(function (string $nested) use (&$parent): void {
                $newParent = RelatedQuery::fromToken($nested)->parent($parent->tree);

                $this->relatedArray[$newParent->tree] = $newParent;

                $parent->nested->push(
                    $parent = $newParent
                );
            });

            $this->loaded();

            return $this;
        });

        $this->loaded();

        return $this;
    }

    private function loaded(): void
    {
        $this->loaded = true;
    }

    private function query(Request $request): ?string
    {
        return $request->input('related') ?? $request->input('include');
    }
}
