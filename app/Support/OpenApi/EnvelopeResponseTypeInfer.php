<?php

namespace App\Support\OpenApi;

use App\Helpers\ResponseInterface;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Support\Type\ArrayItemType_;
use Dedoc\Scramble\Support\Type\ArrayType;
use Dedoc\Scramble\Support\Type\EnumCaseType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\KeyedArrayType;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\Literal\LiteralStringType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\Union;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * Teaches Scramble the shape of laravel-op's response macros (success, error, info):
 * {status, status_code, message, data} with the resource as data, plus pagination meta for collections.
 */
class EnvelopeResponseTypeInfer implements MethodReturnTypeExtension
{
    protected const MACROS = ['success', 'error', 'info'];

    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(ResponseFactory::class) || $type->isInstanceOf(ResponseInterface::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if (! in_array($event->name, self::MACROS, true)) {
            return null;
        }

        $status = $this->status($event->getArg('code', 1, new LiteralIntegerType($event->name === 'error' ? 400 : 200)));

        $data = $event->getArg('data', 0, new ArrayType);

        $envelope = new KeyedArrayType([
            new ArrayItemType_('status', new LiteralStringType($event->name)),
            new ArrayItemType_('status_code', $status instanceof LiteralIntegerType ? $status : new IntegerType),
            new ArrayItemType_('message', new StringType),
            new ArrayItemType_('data', $data),
            ...($this->isCollection($data) ? [new ArrayItemType_('meta', $this->paginationMeta(), isOptional: true)] : []),
        ]);

        return new Generic(JsonResponse::class, [$envelope, $status, new ArrayType]);
    }

    protected function isCollection(Type $type): bool
    {
        return $type instanceof ObjectType && $type->isInstanceOf(ResourceCollection::class);
    }

    /**
     * Pagination details added to the envelope when a collection wraps a paginator.
     */
    protected function paginationMeta(): KeyedArrayType
    {
        return new KeyedArrayType(collect(['current_page', 'last_page', 'per_page', 'total', 'from', 'to'])
            ->map(fn (string $key) => new ArrayItemType_($key, in_array($key, ['from', 'to'], true)
                ? Union::wrap([new IntegerType, new NullType])
                : new IntegerType))
            ->all());
    }

    /**
     * HttpStatus enum cases become their integer value.
     */
    protected function status(Type $type): Type
    {
        if ($type instanceof EnumCaseType && defined($type->name.'::'.$type->caseName)) {
            return new LiteralIntegerType(constant($type->name.'::'.$type->caseName)->value);
        }

        return $type;
    }
}
