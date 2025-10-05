<?php

namespace MaxMage\AgenticCommerce\Api\Data;

interface IdempotencyRecordInterface
{

    public const ID            = 'entity_id';
    public const KEY           = 'idempotency_key';
    public const METHOD        = 'method';
    public const PATH          = 'path';
    public const BODY_HASH     = 'body_hash';
    public const STATUS_CODE   = 'status_code';
    public const RESPONSE_JSON = 'response_json';
    public const CREATED_AT    = 'created_at';

    public function getId(): ?int;

    public function getIdempotencyKey(): string;
    public function setIdempotencyKey(string $idempotencyKey): self;

    public function getMethod(): string;
    public function setMethod(string $httpMethod): self;

    public function getPath(): string;
    public function setPath(string $requestPath): self;

    public function getBodyHash(): string;
    public function setBodyHash(string $bodySha256): self;

    public function getStatusCode(): int;
    public function setStatusCode(int $statusCode): self;

    public function getResponseJson(): string;
    public function setResponseJson(string $responseJson): self;
}
