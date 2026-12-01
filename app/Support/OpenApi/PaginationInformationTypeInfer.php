<?php

namespace App\Support\OpenApi;

use App\Http\Resources\ApiCollection;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\Union;

/**
 * Documents the pagination `links` and `meta` keys exactly as `config/resource-modifier.php` emits them.
 */
class PaginationInformationTypeInfer implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(ApiCollection::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if ($event->name !== 'paginationInformation') {
            return null;
        }

        $extra = config('resource-modifier.paginated_response_extra', ['meta', 'links']);
        $camelize = config('resource-modifier.prefer_camel_casing', false) === true;
        $nullableString = Union::wrap([new StringType, new NullType]);
        $nullableInteger = Union::wrap([new IntegerType, new NullType]);

        $sections = [
            'links' => $this->section(config('resource-modifier.paginated_response_links', []), fn () => $nullableString, false),
            'meta' => $this->section(
                config('resource-modifier.paginated_response_meta', []),
                fn (string $key) => in_array($key, ['to', 'from'], true) ? $nullableInteger : ($key === 'path' ? $nullableString : new IntegerType),
                $camelize,
            ),
        ];

        return new KeyedArrayType(collect($sections)
            ->filter(fn ($type, string $name) => in_array($name, $extra, true) || isset($extra[$name]))
            ->map(fn (KeyedArrayType $type, string $name) => new ArrayItemType_($extra[$name] ?? $name, $type))
            ->values()
            ->all());
    }

    /**
     * @param  array<string, string>  $keys  paginator key => response key
     * @param  callable(string): Type  $typeOf
     */
    protected function section(array $keys, callable $typeOf, bool $camelize): KeyedArrayType
    {
        return new KeyedArrayType(collect($keys)
            ->map(fn (string $as, string $key) => new ArrayItemType_(
                $camelize ? str($as)->camel()->toString() : $as,
                $typeOf($key),
            ))
            ->values()
            ->all());
    }
}
