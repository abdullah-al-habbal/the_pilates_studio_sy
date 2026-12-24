<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Support\Facades\Gate;

/** Every records screen, in sidebar order (config/operations_screens.php). */
final class ScreenRegistry
{
    public function find(string $key): ?Screen
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, Screen> */
    public function all(): array
    {
        $screens = [];

        foreach (config('operations_screens') as $class) {
            $screen = app($class);
            $screens[$screen->key()] = $screen;
        }

        return $screens;
    }

    /** @return array<string, list<Screen>> what the signed-in person may open, by sidebar heading */
    public function allowedByGroup(): array
    {
        $groups = [];

        foreach ($this->all() as $screen) {
            if (Gate::allows($screen->gate())) {
                $groups[$screen->group()][] = $screen;
            }
        }

        return $groups;
    }
}
