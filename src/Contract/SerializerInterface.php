<?php

declare(strict_types=1);

namespace BillbeeDe\BillbeeAPI\Contract;

use BillbeeDe\BillbeeAPI\Exception\SerializationException;

interface SerializerInterface
{
    /**
     * @template T of object
     * @param class-string<T> $type
     * @return T
     * @throws SerializationException
     */
    public function deserialize(string $json, string $type): mixed;

    /**
     * @template T of object
     * @param class-string<T> $type
     * @return list<T>
     * @throws SerializationException
     */
    public function deserializeList(string $json, string $type): array;

    /**
     * @throws SerializationException
     */
    public function serialize(mixed $data): string;

    /**
     * @return array<string, mixed>
     * @throws SerializationException
     */
    public function toArray(mixed $data): array;
}
