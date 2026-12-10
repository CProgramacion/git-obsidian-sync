<?php

declare(strict_types=1);

namespace App\Domain\Code;

enum TypeKind: string
{
    case ClassType = 'clase';
    case InterfaceType = 'interfaz';
    case TraitType = 'trait';
    case EnumType = 'enum';
    case TypeAlias = 'tipo';

    public function label(): string
    {
        return match ($this) {
            self::ClassType => 'Clase',
            self::InterfaceType => 'Interfaz',
            self::TraitType => 'Trait',
            self::EnumType => 'Enum',
            self::TypeAlias => 'Tipo',
        };
    }
}
