<?php

namespace App\Livewire\Channels;

use App\Models\Channel;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Números de WhatsApp')]
class Index extends Component
{
    public function render()
    {
        return view('livewire.channels.index', [
            'channels' => Channel::with(['tenant:id,name', 'botRole:id,name'])->orderBy('tenant_id')->orderBy('name')->get(),
        ]);
    }
}
