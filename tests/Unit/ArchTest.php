<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Apaczka')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Apaczka\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Apaczka\Exceptions')
    ->toExtend('Beziworld\Apaczka\Exceptions\ApaczkaException')
    ->ignoring('Beziworld\Apaczka\Exceptions\ApaczkaException');
