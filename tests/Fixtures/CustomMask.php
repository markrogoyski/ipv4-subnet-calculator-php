<?php

declare(strict_types=1);

namespace IPv4\Tests\Fixtures;

use IPv4\Mask;

/**
 * A Mask implementation from outside the library.
 *
 * Its string form, 0.0.0.0, is both a valid subnet mask and a valid wildcard mask, so a method that converted it to a
 * string would accept it rather than fail.
 */
final class CustomMask implements Mask
{
    /** @inheritDoc */
    public function prefix(): int
    {
        return 0;
    }

    /** @inheritDoc */
    public function asQuads(): string
    {
        return '0.0.0.0';
    }

    /** @inheritDoc */
    public function asArray(): array
    {
        return ['0', '0', '0', '0'];
    }

    /** @inheritDoc */
    public function asHex(): string
    {
        return '00000000';
    }

    /** @inheritDoc */
    public function asBinary(): string
    {
        return \str_repeat('0', 32);
    }

    /** @inheritDoc */
    public function asInteger(): int
    {
        return 0;
    }

    /** @inheritDoc */
    public function __toString(): string
    {
        return $this->asQuads();
    }

    /** @inheritDoc */
    public function jsonSerialize(): string
    {
        return $this->asQuads();
    }
}
