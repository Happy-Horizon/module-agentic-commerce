<?php

namespace MaxMage\AgenticCommerce\Api;

use MaxMage\AgenticCommerce\Api\Data\IdempotencyRecordInterface;

interface IdempotencyRepositoryInterface
{

    public function getByKey(string $idempotencyKey): ?IdempotencyRecordInterface;

    /**
     * Persist the response for an idempotent request. If the key exists but the request
     * fingerprint (method/path/bodyHash) differs, throw AlreadyExistsException.
     */
    public function saveResponse(
        string $idempotencyKey,
        string $httpMethod,
        string $requestPath,
        string $bodySha256,
        int $statusCode,
        array $responsePayload
    ): IdempotencyRecordInterface;
}
