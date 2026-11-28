<?php

declare(strict_types=1);

namespace GrommasDietz\KirbyPlugin\Fields;

use Kirby\Form\Field\DisplayField;
use Kirby\Reflection\Attributes\Prop;

final class DemoField extends DisplayField
{
    #[Prop]
    protected string $message = 'Your custom field';

    public function message(): string
    {
        return $this->message;
    }
}
