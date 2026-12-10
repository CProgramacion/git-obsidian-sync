<?php

declare(strict_types=1);

namespace App\Domain\Code;

enum Visibility: string
{
    case Public = 'public';
    case Protected = 'protected';
    case Private = 'private';
}
