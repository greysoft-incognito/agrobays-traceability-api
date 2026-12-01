<?php

namespace App\Support\OpenApi;

use App\Http\Resources\ApiCollection;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Infer\Extensions\Event\MethodCallEvent;
use Dedoc\Scramble\Infer\Extensions\MethodReturnTypeExtension;
use Dedoc\Scramble\Infer\Scope\GlobalScope;
use Dedoc\Scramble\Infer\Services\ReferenceTypeResolver;
use Dedoc\Scramble\Support\Type\EnumCaseType;
use Dedoc\Scramble\Support\Type\Generic;
use Dedoc\Scramble\Support\Type\Literal\LiteralIntegerType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Reference\MethodCallReferenceType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Http\JsonResponse;

/**
 * Documents the HTTP status a resource is given through `respond()`.
 */
class RespondStatusTypeInfer implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(ApiResource::class) || $type->isInstanceOf(ApiCollection::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if ($event->name !== 'respond') {
            return null;
        }

        $status = $this->status($event->getArg('status', 0, new LiteralIntegerType(200)));

        if (! $status instanceof LiteralIntegerType) {
            return null;
        }

        $response = ReferenceTypeResolver::getInstance()->resolve(
            new GlobalScope,
            new MethodCallReferenceType($event->getInstance(), 'response', []),
        );

        if (! $response instanceof Generic || ! $response->isInstanceOf(JsonResponse::class)) {
            return null;
        }

        $response->templateTypes[1] = $status;

        return $response;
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
