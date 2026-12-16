<?php

declare(strict_types=1);

namespace App;

interface CodeGenerator
{
    public function generate(): string;
}
