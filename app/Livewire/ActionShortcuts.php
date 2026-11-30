<?php

namespace App\Livewire;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Livewire\Component;

class ActionShortcuts extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    public function logList(): Action
    {
        return Action::make('logList')
            ->color('success')
            ->keyBindings(['command+m', 'ctrl+m'])
            ->extraAttributes(['class' => 'py-24'])
            ->url('https://pemira.userjot.com/?cursor=1&order=top&limit=10')
            ->openUrlInNewTab()
            ->icon('heroicon-m-arrow-top-right-on-square');
    }

    public function render()
    {
        return <<<'HTML'
            <div class="w-full">
                {{ $this->logList }}
            </div>
        HTML;
    }
}
