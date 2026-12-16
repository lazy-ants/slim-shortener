<?php

declare(strict_types=1);

namespace App;

final class RandomCodeGenerator implements CodeGenerator
{
    private const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function __construct(private readonly int $length = 7)
    {
        if ($length < 4) {
            throw new \InvalidArgumentException('Code length must be at least 4');
        }
    }

    public function generate(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < $this->length; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }
}
