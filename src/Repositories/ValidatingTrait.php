<?php

namespace Binaryk\LaravelRestify\Repositories;

use Binaryk\LaravelRestify\Fields\BelongsToMany;
use Binaryk\LaravelRestify\Fields\Field;
use Binaryk\LaravelRestify\Fields\FieldCollection;
use Binaryk\LaravelRestify\Http\Requests\RestifyRequest;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ConcreteValidator;

trait ValidatingTrait
{
    /**
     * @return FieldCollection<array-key, Field>
     */
    abstract public function collectFields(RestifyRequest $request);

    /**
     * @return Model
     */
    abstract public static function newModel();

    /**
     * @param  array<string, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForStoring(RestifyRequest $request, ?array $plainPayload = null)
    {
        /**
         * @var Repository $on
         */
        $on = static::resolveWith(static::newModel());

        $messages = $on->collectFields($request)->flatMap(function ($k) {
            $messages = [];
            foreach ($k->messages as $ruleFor => $message) {
                $messages[$k->attribute.'.'.$ruleFor] = $message;
            }

            return $messages;
        })->toArray();

        return Validator::make(
            $plainPayload ?? $request->all(),
            $on->getStoringRules($request),
            $messages
        )->after(function ($validator) use ($request) {
            static::afterValidation($request, $validator);
            static::afterStoringValidation($request, $validator);
        });
    }

    /**
     * @param  array<array-key, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForStoringBulk(RestifyRequest $request, ?array $plainPayload = null)
    {
        $on = static::resolveWith(static::newModel());

        $messages = $on->collectFields($request)->flatMap(function ($k) {
            $messages = [];
            foreach ($k->messages as $ruleFor => $message) {
                $messages['*.'.$k->attribute.'.'.$ruleFor] = $message;
            }

            return $messages;
        })->toArray();

        return Validator::make(
            $plainPayload ?? $request->payload(),
            $on->getStoringBulkRules($request),
            $messages
        )->after(function ($validator) use ($request) {
            static::afterValidation($request, $validator);
            static::afterStoringBulkValidation($request, $validator);
        });
    }

    /**
     * Validate a resource update request.
     *
     * @param  Repository|null  $resource
     * @return void
     */
    public static function validateForUpdate(RestifyRequest $request, $resource = null)
    {
        static::validatorForUpdate($request, $resource)->validate();
    }

    /**
     * @param  Repository|null  $resource
     * @param  array<string, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForUpdate(RestifyRequest $request, $resource = null, ?array $plainPayload = null)
    {
        /**
         * @var Repository $on
         */
        $on = $resource ?? static::resolveWith(static::newModel());

        $messages = $on->collectFields($request)->flatMap(function ($k) {
            $messages = [];
            foreach ($k->messages as $ruleFor => $message) {
                $messages[$k->attribute.'.'.$ruleFor] = $message;
            }

            return $messages;
        })->toArray();

        return Validator::make(
            $plainPayload ?? $request->all(),
            $on->getUpdatingRules($request),
            $messages
        )->after(function ($validator) use ($request) {
            static::afterValidation($request, $validator);
            static::afterUpdatingValidation($request, $validator);
        });
    }

    /**
     * @param  Repository|null  $resource
     * @param  array<string, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForPatch(RestifyRequest $request, $resource = null, ?array $plainPayload = null)
    {
        /** * @var Repository $on */
        $on = $resource ?? static::resolveWith(static::newModel());

        $messages = $on->collectFields($request)
            ->intersectByKeys($request->json()->keys())
            ->flatMap(function ($k) {
                $messages = [];
                foreach ($k->messages as $ruleFor => $message) {
                    $messages[$k->attribute.'.'.$ruleFor] = $message;
                }

                return $messages;
            })->toArray();

        return Validator::make(
            $plainPayload ?? $request->all(),
            collect($on->getUpdatingRules($request))->intersectByKeys($request->json())->all(),
            $messages
        )->after(function ($validator) use ($request) {
            static::afterValidation($request, $validator);
            static::afterUpdatingValidation($request, $validator);
        });
    }

    /**
     * @param  Repository|null  $resource
     * @param  array<string, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForAttach(RestifyRequest $request, $resource = null, ?array $plainPayload = null)
    {
        /** * @var Repository $on */
        $on = $resource ?? static::resolveWith(static::newModel());

        /** * @var BelongsToMany $field */
        $field = $on::collectRelated()
            ->forManyToManyRelations($request)
            ->firstWhere('attribute', $request->relatedRepositoryKey());

        $pivotFields = $field->collectPivotFields();

        $messages = $pivotFields->flatMap(fn (Field $field) => $field->serializeMessages())->all();

        $rules = $pivotFields->mapWithKeys(function (Field $k) {
            return [
                $k->attribute => $k->getStoringRules(),
            ];
        })->all();

        return Validator::make($plainPayload ?? $request->all(), $rules, $messages)->after(function ($validator) use (
            $request
        ) {
            static::afterValidation($request, $validator);
            static::afterUpdatingValidation($request, $validator);
        });
    }

    /**
     * @param  Repository|null  $resource
     * @param  array<array-key, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForUpdateBulk(RestifyRequest $request, $resource = null, ?array $plainPayload = null)
    {
        /** * @var Repository $on */
        $on = $resource ?? static::resolveWith(static::newModel());

        $messages = $on->collectFields($request)->flatMap(function ($k) {
            $messages = [];
            foreach ($k->messages as $ruleFor => $message) {
                $messages['*.'.$k->attribute.'.'.$ruleFor] = $message;
            }

            return $messages;
        })->toArray();

        return Validator::make(
            $plainPayload ?? $request->payload(),
            $on->getUpdatingBulkRules($request),
            $messages
        )->after(function ($validator) use ($request) {
            static::afterValidation($request, $validator);
            static::afterUpdatingBulkValidation($request, $validator);
        });
    }

    /**
     * @param  array<string, mixed>|null  $plainPayload
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public static function validatorForDestroyBulk(RestifyRequest $request, ?array $plainPayload = null)
    {
        $keys = $plainPayload ?? ['keys' => $request->isJson() ? $request->json()->all() : $request->post()];

        return Validator::make(
            $keys,
            ['keys.*' => ['required', static::scalarIdRule()]],
        )->after(function (ConcreteValidator $validator) use ($request): void {
            static::afterValidation($request, $validator);
        });
    }

    /**
     * Rejects a bulk row/key id that isn't a plain int or string - an array
     * or object there would otherwise reach the model lookup query and blow
     * up with a 500 instead of a validation error.
     */
    protected static function scalarIdRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_int($value) && ! is_string($value)) {
                $fail(__('The :attribute must be an integer or a string.'));
            }
        };
    }

    /**
     * Handle any post-validation processing.
     *
     * @param  ConcreteValidator  $validator
     * @return void
     */
    protected static function afterValidation(RestifyRequest $request, $validator)
    {
        //
    }

    /**
     * @param  ConcreteValidator  $validator
     * @return void
     */
    protected static function afterStoringValidation(RestifyRequest $request, $validator) {}

    /**
     * @param  ConcreteValidator  $validator
     * @return void
     */
    protected static function afterStoringBulkValidation(RestifyRequest $request, $validator) {}

    /**
     * @param  ConcreteValidator  $validator
     * @return void
     */
    protected static function afterUpdatingValidation(RestifyRequest $request, $validator) {}

    /**
     * @param  ConcreteValidator  $validator
     * @return void
     */
    protected static function afterUpdatingBulkValidation(RestifyRequest $request, $validator) {}

    /**
     * @return array<array-key, mixed>
     */
    public function getStoringRules(RestifyRequest $request)
    {
        return $this->collectFields($request)->mapWithKeys(function (Field $k) {
            return [
                $k->attribute => $k->getStoringRules(),
            ];
        })->toArray();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getStoringBulkRules(RestifyRequest $request)
    {
        return $this->collectFields($request)->mapWithKeys(function (Field $k) {
            return [
                "*.{$k->attribute}" => $k->getStoringBulkRules(),
            ];
        })->toArray();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getUpdatingRules(RestifyRequest $request)
    {
        return $this->collectFields($request)->mapWithKeys(function (Field $k) {
            return [
                $k->attribute => $k->getUpdatingRules(),
            ];
        })->toArray();
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getUpdatingBulkRules(RestifyRequest $request)
    {
        $rules = $this->collectFields($request)->mapWithKeys(function (Field $k) {
            return [
                "*.{$k->attribute}" => $k->getUpdatingBulkRules(),
            ];
        })->toArray();

        $idAttribute = '*.'.Repository::BULK_ID_FIELD;

        /** @var array<int, mixed> $existingIdRules */
        $existingIdRules = $rules[$idAttribute] ?? [];

        // `required` runs first so a missing/null id fails with the required
        // message; `bail` then stops the scalar check and the repository's
        // own id rules (e.g. a DB `exists` check) from running against it.
        $rules[$idAttribute] = Collection::make(['bail', 'required', static::scalarIdRule(), 'distinct'])
            ->merge($existingIdRules)
            ->unique(strict: true)
            ->values()
            ->all();

        return $rules;
    }
}
