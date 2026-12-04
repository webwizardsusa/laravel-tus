<?php

namespace Webwizardsusa\Tus\Exceptions;

use InvalidArgumentException;

class UnknownUploadProfile extends InvalidArgumentException
{
    public static function named(string $name): static
    {
        return new static("No Upload Profile is registered as [{$name}].");
    }
}
