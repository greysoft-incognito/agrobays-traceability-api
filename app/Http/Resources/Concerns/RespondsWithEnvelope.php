<?php

namespace App\Http\Resources\Concerns;

use App\Enums\HttpStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Adds the API's `status`, `status_code` and `message` keys next to `data`, and sets the HTTP
 * status, when a resource is returned from a controller.
 */
trait RespondsWithEnvelope
{
    protected HttpStatus $responseStatus = HttpStatus::OK;

    protected ?string $responseMessage = null;

    protected string $responseType = 'success';

    /**
     * @param  'success'|'info'  $type
     */
    public function respond(HttpStatus $status = HttpStatus::OK, ?string $message = null, string $type = 'success'): static
    {
        $this->responseStatus = $status;
        $this->responseMessage = $message;
        $this->responseType = $type;

        return $this;
    }

    /**
     * @return array{status: 'success'|'info', status_code: int, message: string}
     */
    public function with(Request $request): array
    {
        return [
            'status' => $this->responseType,
            'status_code' => (int) $this->responseStatus->value,
            'message' => (string) ($this->responseMessage ?? HttpStatus::message($this->responseStatus)),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode($this->responseStatus->value);
    }
}
