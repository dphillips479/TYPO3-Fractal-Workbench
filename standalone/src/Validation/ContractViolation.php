<?php

declare(strict_types=1);

namespace Typo3Fractal\Validation;

use InvalidArgumentException;
use JsonSerializable;

final readonly class ContractViolation implements JsonSerializable
{
    public function __construct(
        public string $code,
        public string $path,
        public string $message,
        public ?string $sourceComponent = null,
        public ?string $sourceFile = null,
    ) {
        if (!in_array($code, ViolationCode::all(), true)) {
            throw new InvalidArgumentException(sprintf('Unknown contract violation code "%s".', $code));
        }
        if ($path !== '' && !str_starts_with($path, '/')) {
            throw new InvalidArgumentException('Contract violation paths must be RFC 6901 JSON Pointers.');
        }
        if ($message === '') {
            throw new InvalidArgumentException('Contract violation messages must not be empty.');
        }
    }

    /**
     * Source context is deliberately not part of the public error shape.
     *
     * @return array{code: string, path: string, message: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'path' => $this->path,
            'message' => $this->message,
        ];
    }

    /**
     * @return array{code: string, path: string, message: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
