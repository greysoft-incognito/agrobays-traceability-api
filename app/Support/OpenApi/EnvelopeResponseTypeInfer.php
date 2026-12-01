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
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;

/**
 * Teaches Scramble the shape of laravel-op's response macros (success, error, info):
 * {status, status_code, message, data} with the resource as data.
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

        $envelope = new KeyedArrayType([
            new ArrayItemType_('status', new LiteralStringType($event->name)),
            new ArrayItemType_('status_code', $status instanceof LiteralIntegerType ? $status : new IntegerType),
            new ArrayItemType_('message', new StringType),
            new ArrayItemType_('data', $event->getArg('data', 0, new ArrayType)),
        ]);

        return new Generic(JsonResponse::class, [$envelope, $status, new ArrayType]);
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
