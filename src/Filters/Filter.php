<?php

namespace Binaryk\LaravelRestify\Filters;

use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Binaryk\LaravelRestify\Repositories\Repository;
use Binaryk\LaravelRestify\Restify;
use Binaryk\LaravelRestify\Traits\Make;
use Binaryk\LaravelRestify\Traits\Metable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use JsonSerializable;
use ReturnTypeWillChange;

abstract class Filter implements JsonSerializable
{
    use HasMode;
    use Make;
    use Metable;

    public string $type = 'value';

    public ?string $title = null;

    public string $description = '';

    public string $placeholder = '';

    public ?string $column = null;

    /** @var (Closure(RestifyRequest): bool)|null */
    public ?Closure $canSeeCallback = null;

    /** @var string|null */
    public static $uriKey;

    public ?string $relatedRepositoryKey = null;

    public ?string $relatedRepositoryTitle = null;

    public bool $advanced = false;

    public Repository $repository;

    public function __construct()
    {
        if ($this instanceof AdvancedFilter) {
            $this->setAdvanced();
        }

        if ($this instanceof SearchableFilter) {
            $this->type = $this->type ?? SearchableFilter::TYPE;
        }

        if ($this instanceof SortableFilter) {
            $this->type = $this->type ?? SortableFilter::TYPE;
        }

        if ($this instanceof MatchFilter) {
            $this->type = $this->type ?? MatchFilter::TYPE;
        }

        $this->booted();
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    abstract public function filter(RestifyRequest $request, Builder|Relation $query, $value);

    /**
     * @param  Closure(RestifyRequest): bool  $callback
     * @return $this
     */
    public function canSee(Closure $callback)
    {
        $this->canSeeCallback = $callback;

        return $this;
    }

    public function authorizedToSee(RestifyRequest $request): bool
    {
        return $this->canSeeCallback ? call_user_func($this->canSeeCallback, $request) : true;
    }

    public function key(): string
    {
        return static::class;
    }

    /**
     * @deprecated use `column()` instead
     */
    public function getColumn(): ?string
    {
        return $this->column;
    }

    public function column(): ?string
    {
        return $this->column;
    }

    public function qualifyColumn(): string
    {
        $column = (string) $this->column;

        if (Str::contains($column, '.attributes')) {
            return Str::replace('.attributes', '', $column);
        }

        return $column;
    }

    public function getQueryKey(): ?string
    {
        return Str::after($this->column(), '.');
    }

    /** @return $this */
    public function setColumn(string $column): self
    {
        $this->column = $column;

        return $this;
    }

    /** @return $this */
    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /**
     * @param  mixed  $value
     * @return bool
     */
    public function invalidPayloadValue(Request $request, $value)
    {
        if (is_array($value)) {
            return count($value) < 1;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        return is_null($value);
    }

    public function getRelatedRepositoryKey(): ?string
    {
        return $this->relatedRepositoryKey;
    }

    /** @return $this */
    public function setRelatedRepositoryKey(string $repositoryKey): self
    {
        $this->relatedRepositoryKey = $repositoryKey;

        return $this;
    }

    /** @return $this */
    public function setRelatedRepositoryTitle(string $title): self
    {
        $this->relatedRepositoryTitle = $title;

        return $this;
    }

    /** @return $this */
    public function setRepository(Repository $repository): self
    {
        $this->repository = $repository;

        return $this;
    }

    /** @return $this */
    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function repository(): ?Repository
    {
        if (! isset($this->repository)) {
            return null;
        }

        return $this->repository;
    }

    /** @return $this */
    public function setAdvanced(bool $advanced = true): self
    {
        $this->advanced = true;

        return $this;
    }

    /**
     * @return array{key: string, url: string, display_key: mixed, label: string}|null
     */
    public function getRelatedRepository(): ?array
    {
        return ($key = $this->getRelatedRepositoryKey())
            ? with(Restify::repositoryClassForKey($key), function ($repository = null) {
                if (is_subclass_of($repository, Repository::class)) {
                    return [
                        'key' => $repository::uriKey(),
                        'url' => Restify::path($repository::uriKey()),
                        'display_key' => $this->relatedRepositoryTitle ?? $repository::$title,
                        'label' => $repository::label(),
                    ];
                }
            })
            : null;
    }

    /**
     * Get the URI key for the filter.
     */
    public static function uriKey(): string
    {
        if (property_exists(static::class, 'uriKey') && is_string(static::$uriKey)) {
            return static::$uriKey;
        }

        $kebabWithoutFilter = Str::kebab(Str::replaceLast('Filter', '', class_basename(get_called_class())));

        return Str::plural($kebabWithoutFilter);
    }

    public function isAdvanced(): bool
    {
        return $this instanceof AdvancedFilter;
    }

    #[ReturnTypeWillChange]
    public function jsonSerialize()
    {
        $serialized = with([
            'type' => $this->getType(),
            'advanced' => $this->advanced,
            'title' => $this->title(),
            'description' => $this->description(),
            'placeholder' => $this->placeholder(),
            'column' => $this->column(),
            'key' => static::uriKey(),
        ], function (array $initial) {
            return $this->relatedRepositoryKey ? array_merge($initial, [
                'repository' => $this->getRelatedRepository(),
            ]) : $initial;
        });

        if ($this->isAdvanced()) {
            $serialized = array_merge($serialized, [
                'rules' => $this->rules(app(Request::class)),
                'options' => method_exists($this, 'options')
                    ? collect($this->options(app(Request::class)))->map(function ($key, $value) {
                        return is_array($value) ? ($value + ['property' => $key]) : ['label' => $key, 'property' => $value];
                    })->values()->all()
                    : [],
            ]);
        }

        return array_merge($serialized, $this->meta());
    }

    /** @return $this */
    public function dd(): self
    {
        dd($this);

        return $this;
    }

    /**
     * @return void
     */
    protected function booted() {}

    public function getType(): string
    {
        return $this->type;
    }

    protected function title(): string
    {
        if ($this->title) {
            return $this->title;
        }

        if ($column = $this->column()) {
            return Str::title(Str::snake(Str::studly($column), ' '));
        }

        return $this->title ?? Str::title(Str::snake(class_basename(static::class), ' '));
    }

    protected function description(): string
    {
        return $this->description;
    }

    protected function placeholder(): string
    {
        return $this->placeholder;
    }

    /** @return $this */
    public function setPlaceholder(string $placeholder): self
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    /** @return $this */
    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }
}
