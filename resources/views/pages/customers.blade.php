<?php

use App\Models\Customer;
use App\Models\PreOrder;
use App\Models\Sale;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Customers')] class extends Component
{
    public string $search = '';
    public string $name = '';
    public string $phone = '';
    public bool $showForm = false;

    #[Locked]
    public ?int $editId = null;

    public function create(): void
    {
        $this->reset('editId', 'name', 'phone');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $customer = Customer::findOrFail($id);
        $this->create();
        $this->editId = $customer->id;
        $this->name = $customer->name;
        $this->phone = $customer->phone ?? '';
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->phone = trim($this->phone);
        $this->validate(['name' => 'required|string|max:255', 'phone' => 'nullable|string|max:255']);
        $customer = $this->editId ? Customer::findOrFail($this->editId) : new Customer;
        $customer->fill(['name' => $this->name, 'phone' => $this->phone ?: null])->save();
        $this->closeForm();
    }

    public function delete(int $id): void
    {
        Customer::findOrFail($id)->deleteWithoutHistory();
        $this->resetValidation('customer');
    }

    public function with(): array
    {
        $customers = Customer::matching($this->search)->orderBy('name')->get();
        $ids = $customers->modelKeys();
        $orders = PreOrder::whereIn('customer_id', $ids)->selectRaw(
            "customer_id, COUNT(*) AS history_count, SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) AS open_count"
        )->groupBy('customer_id')->get()->keyBy('customer_id');
        $sales = Sale::whereIn('customer_id', $ids)->selectRaw(
            'customer_id, COUNT(*) AS history_count, SUM(CASE WHEN settled_at IS NULL THEN total - deposit ELSE 0 END) AS balance'
        )->groupBy('customer_id')->get()->keyBy('customer_id');

        return ['customers' => $customers, 'orders' => $orders, 'sales' => $sales];
    }
};
?>

<x-panel class="space-y-4">
    <x-page-header title="Customers">
        <x-button variant="primary" wire:click="create">+ Customer</x-button>
    </x-page-header>
    <x-input type="search" wire:model.live.debounce.250ms="search" placeholder="Search name or phone" aria-label="Search customers" />
    @error('customer') <x-card role="alert" class="!bg-berry text-sm text-berry-ink">{{ $message }}</x-card> @enderror

    <x-card class="divide-y divide-line !p-0" wire:loading.class="opacity-50">
        @forelse ($customers as $customer)
            @php $hasHistory = isset($orders[$customer->id]) || isset($sales[$customer->id]); @endphp
            <div wire:key="customer-{{ $customer->id }}" class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="min-w-0 flex-1 break-words">
                    <a href="{{ route('customers.show', $customer, absolute: false) }}" wire:navigate class="font-semibold text-moss underline">{{ $customer->name }}</a>
                    @if ($customer->phone) <p class="text-sm text-muted">{{ $customer->phone }}</p> @endif
                    <p class="text-sm text-muted">{{ $orders[$customer->id]->open_count ?? 0 }} open {{ \Illuminate\Support\Str::plural("pre-order", $orders[$customer->id]->open_count ?? 0) }} · <strong>Unpaid {{ idr($sales[$customer->id]->balance ?? 0) }}</strong></p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-button wire:click="edit({{ $customer->id }})">Edit</x-button>
                    <x-button variant="danger" wire:click="delete({{ $customer->id }})" wire:confirm="Delete this customer?" :disabled="$hasHistory" :aria-describedby="$hasHistory ? 'reason-'.$customer->id : null">Delete</x-button>
                    @if ($hasHistory)<span id="reason-{{ $customer->id }}" class="text-xs text-muted">Has pre-orders or sales</span>@endif
                </div>
            </div>
        @empty
            <x-empty-state :message="$search === '' ? 'No customers yet.' : 'No matching customers.'" />
        @endforelse
    </x-card>

    @if ($showForm)
        <x-shop-dialog close="closeForm" action="save" :title="$editId ? 'Edit customer' : 'New customer'" confirm="Save">
            <x-input label="Name" type="text" wire:model="name" maxlength="255" />
            @error('name') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            <x-input label="Phone (optional)" type="tel" wire:model="phone" maxlength="255" />
            @error('phone') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
        </x-shop-dialog>
    @endif
</x-panel>
