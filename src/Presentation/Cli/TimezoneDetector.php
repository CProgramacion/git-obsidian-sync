<?php

declare(strict_types=1);

namespace App\Presentation\Cli;

use DateTimeZone;

/**
 * Si php.ini no define date.timezone, intenta usar la zona horaria del sistema para que los
 * commits nocturnos no se agrupen en el día equivocado del reporte. GIT_OBSIDIAN_TZ tiene prioridad.
 */
final class TimezoneDetector
{
    public function detect(): ?string
    {
        foreach ([getenv('GIT_OBSIDIAN_TZ'), getenv('TZ')] as $candidate) {
            if (is_string($candidate) && $this->isValid(ltrim($candidate, ':'))) {
                return ltrim($candidate, ':');
            }
        }

        if (ini_get('date.timezone') !== false && ini_get('date.timezone') !== '') {
            return null;
        }

        if (is_file('/etc/timezone')) {
            $name = trim((string) file_get_contents('/etc/timezone'));
            if ($this->isValid($name)) {
                return $name;
            }
        }

        if (is_link('/etc/localtime')) {
            $target = (string) readlink('/etc/localtime');
            if (preg_match('#zoneinfo/(.+)$#', $target, $match) === 1 && $this->isValid($match[1])) {
                return $match[1];
            }
        }

        return null;
    }

    public function apply(): void
    {
        $timezone = $this->detect();
        if ($timezone !== null) {
            date_default_timezone_set($timezone);
        }
    }

    private function isValid(string $name): bool
    {
        return $name !== '' && in_array($name, DateTimeZone::listIdentifiers(), true);
    }
}
