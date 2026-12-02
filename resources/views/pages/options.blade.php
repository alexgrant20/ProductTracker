<?php

use App\Models\OptionGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Option groups')] class extends Component
{
    #[Locked]
    public ?int $editId = null;

    public bool $showForm = false;

    public string $name = '';

    public array $rows = [];

    public ?int $defaultRow = null;

    public function open(?int $id = null): void
    {
        $this->reset('name', 'rows', 'defaultRow');
        $this->resetErrorBag();
        $this->editId = $id;
        if ($id === null) {
            $this->addOption();
            $this->defaultRow = 0;
        } else {
            $group = OptionGroup::with('options')->findOrFail($id);
            $this->name = $group->name;
            foreach ($group->options as $option) {
                if ($option->is_default) {
                    $this->defaultRow = count($this->rows);
                }
                $this->rows[] = $option->only('id', 'name', 'extra_price');
            }
        }
        $this->showForm = true;
    }

    public function addOption(): void
    {
        $this->rows[] = ['id' => null, 'name' => '', 'extra_price' => 0];
    }

    public function removeOption(int $index): void
    {
        unset($this->rows[$index]);
        if ($this->defaultRow === $index) {
            $this->defaultRow = null;
        }
    }

    public function save(): void
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'rows' => 'required|array|min:1',
            'rows.*.id' => 'nullable|integer|distinct',
            'rows.*.name' => 'required|string|max:255',
            'rows.*.extra_price' => 'required|integer|min:0|max:1000000000',
            'defaultRow' => ['required', 'integer', Illuminate\Validation\Rule::in(array_keys($this->rows))],
        ], ['defaultRow.required' => 'Choose one default option.', 'defaultRow.in' => 'Choose one default option.']);

        DB::transaction(function () {
            $group = $this->editId ? OptionGroup::lockForUpdate()->findOrFail($this->editId) : new OptionGroup;
            $group->fill(['name' => $this->name])->save();
            $ids = [];
            foreach ($this->rows as $index => $row) {
                $option = isset($row['id']) ? $group->options()->findOrFail($row['id']) : new App\Models\Option;
                $option->fill(['name' => $row['name'], 'extra_price' => $row['extra_price'], 'is_default' => $index === $this->defaultRow]);
                $group->options()->save($option);
                $ids[] = $option->id;
            }
            $group->options()->whereNotIn('id', $ids)->delete();
        }, 3);
        $this->showForm = false;
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $group = OptionGroup::lockForUpdate()->findOrFail($id);
            if ($group->products()->exists()) {
                throw ValidationException::withMessages(['delete' => 'This option group is used by a product.']);
            }
            $group->delete();
        }, 3);
    }

    public function with(): array
    {
        $counts = DB::table('option_group_product')->selectRaw('option_group_id, COUNT(*) as product_count')
            ->groupBy('option_group_id')->pluck('product_count', 'option_group_id');

        return ['groups' => OptionGroup::with('options')->orderBy('name')->get(), 'counts' => $counts];
    }
};
?>

<x-panel class="space-y-4">
    <x-page-header title="Option groups">
        <x-button variant="primary" wire:click="open">+ New group</x-button>
    </x-page-header>
    <x-product-tabs />
    @error('delete') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
    @forelse ($groups as $group)
        <x-card class="space-y-2" wire:key="group-{{ $group->id }}">
            <h2 class="break-words font-semibold">{{ $group->name }}</h2>
            <ul class="space-y-1">
                @foreach ($group->options as $option)
                    <li class="flex flex-wrap gap-x-2 text-sm">
                        <span class="min-w-0 break-all">{{ $option->name }}</span>
                        <span>{{ idr($option->extra_price) }}</span>
                        @if ($option->is_default) <x-pill tone="sprout">Default</x-pill> @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-muted">Used by {{ ($counts[$group->id] ?? 0) }} products</p>
            <x-button wire:click="open({{ $group->id }})">Edit</x-button>
            <x-button variant="danger" wire:click="delete({{ $group->id }})" wire:confirm="Delete this option group?" :disabled="(bool) ($counts[$group->id] ?? 0)"
                :aria-label="($counts[$group->id] ?? 0) ? 'Delete unavailable because products use this group' : null">Delete</x-button>
        </x-card>
    @empty
        <x-card><x-empty-state message="No option groups yet." /></x-card>
    @endforelse

    @if ($showForm)
        <div class="fixed inset-0 z-30 flex items-end justify-center bg-ink/40 md:items-center" wire:click.self="$set('showForm', false)">
            <form wire:submit="save" class="max-h-[90dvh] w-full max-w-md space-y-3 overflow-y-auto rounded-t-[26px] bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(30,42,28,.18)] md:rounded-2xl">
                <div class="mx-auto h-1 w-9 rounded-full bg-line md:hidden" aria-hidden="true"></div>
                <h2 class="text-lg font-extrabold">{{ $editId ? 'Edit option group' : 'New option group' }}</h2>
                <x-input label="Group name" wire:model="name" />
                <fieldset class="space-y-2">
                    <legend class="font-semibold">Options</legend>
                    @foreach ($rows as $index => $row)
                        <div class="grid grid-cols-2 gap-2" wire:key="option-row-{{ $index }}">
                            <x-input label="Option name" wire:model="rows.{{ $index }}.name" />
                            <x-input label="Extra price (Rp)" type="number" min="0" wire:model="rows.{{ $index }}.extra_price" />
                            <label class="text-sm"><input type="radio" class="size-4 accent-moss focus-visible:outline-moss" name="default-option" wire:model.number="defaultRow" value="{{ $index }}"> Default</label>
                            <x-button type="button" wire:click="removeOption({{ $index }})">Remove</x-button>
                        </div>
                    @endforeach
                    <x-button type="button" wire:click="addOption">+ Add option</x-button>
                </fieldset>
                @foreach ($errors->all() as $error)
                    <p class="text-sm text-berry-ink">{{ $error }}</p>
                @endforeach
                <div class="flex justify-end gap-2">
                    <x-button type="button" wire:click="$set('showForm', false)">Cancel</x-button>
                    <x-button type="submit" variant="primary">Save</x-button>
                </div>
            </form>
        </div>
    @endif
</x-panel>
