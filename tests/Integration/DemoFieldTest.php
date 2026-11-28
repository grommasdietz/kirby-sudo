<?php

declare(strict_types=1);

namespace Kirby\Plugin\Tests\Integration;

use GrommasDietz\KirbyPlugin\Fields\DemoField;
use Kirby\Form\Field;
use Kirby\Plugin\Tests\TestCase;

final class DemoFieldTest extends TestCase
{
    public function testDemoFieldKeepsPlainTextAndStoresNoContent(): void
    {
        $app = $this->bootKirby();
        $class = Field::resolve('demo');
        $field = new $class(model: $app->site(), name: 'demo', message: '<b>Example</b>');
        self::assertInstanceOf(DemoField::class, $field);
        self::assertSame('<b>Example</b>', $field->message());
        self::assertFalse($field->hasValue());
    }
}
