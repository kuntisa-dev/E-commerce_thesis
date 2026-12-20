<?php

namespace App\Filament\Pages;

/** Keep existing bookmarks on the same gated editor. */
class Permissions extends ManageAccess
{
    public function mount(): void
    {
        parent::mount();
        $this->openCatalog();
    }
}
