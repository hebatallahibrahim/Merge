<?php

namespace App\Crs\Filament\Forms\Components;

use Filament\Forms\Components\Toggle;

class CustomToggle extends Toggle
{
    protected string $view = 'crs.filament.components.custom-toggle';
    protected bool $isTitle = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Suppresses default wrapper label above the component
        $this->hiddenLabel();
    }

    /**
     * Enable or disable the bottom border line
     */
    public function title(bool $title = true): static
    {
        $this->isTitle = $title;

        return $this;
    }

    public function isTitle(): bool
    {
        return $this->isTitle;
    }
}