<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OrderParser
{
    public function menu(): string
    {
        $variants = $this->menuVariants();
        if ($variants->isEmpty()) {
            return 'No products yet.';
        }

        $lines = ['Menu'];
        foreach ($variants as $index => $variant) {
            $lines[] = ($index + 1).". {$variant->label} · ".idr($variant->price);
        }

        $groups = OptionGroup::whereHas('products')->with(['options' => fn ($query) => $query->orderBy('id')])->orderBy('id')->get();
        if ($groups->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Options';
            foreach ($groups as $group) {
                $lines[] = $group->name.': '.$group->options
                    ->map(fn (Option $option): string => $option->name.($option->is_default ? ' (default)' : ''))
                    ->implode(' / ');
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Read a PO or SALE template into the draft the webhook controller validates.
     * Returns null when the message is not a template.
     *
     * @return array{type: string, customer_name: ?string, items: list<array{variant_id: int, option_ids: list<int>, qty: int}>, pickup_date: ?string, pickup_time: ?string, sale_date: null, deposit: int, deposit_method: ?string, payment: ?string, note: ?string}|null
     */
    public function parse(string $text): ?array
    {
        $lines = preg_split('/\R/', $text);
        $start = array_key_first(array_filter($lines, fn (string $line): bool => trim($line) !== ''));
        if ($start === null) {
            return null;
        }

        $type = match (strtoupper(trim($lines[$start]))) {
            'PO' => 'pre_order',
            'SALE' => 'sale',
            default => null,
        };
        if ($type === null) {
            return null;
        }

        $isPreOrder = $type === 'pre_order';
        $draft = [
            'type' => $type, 'customer_name' => null, 'items' => [], 'pickup_date' => null, 'pickup_time' => null,
            'sale_date' => null, 'deposit' => 0, 'deposit_method' => null, 'payment' => null, 'note' => null,
        ];
        $methods = array_column(PaymentMethod::cases(), 'value');
        $variants = $this->menuVariants();

        foreach (array_slice($lines, $start + 1, preserve_keys: true) as $index => $raw) {
            $line = trim($raw);
            $number = $index + 1;
            if ($line === '') {
                continue;
            }

            if (preg_match('/^(\d+)\s*x\s*(\d+)(.*)$/i', $line, $match)) {
                $draft['items'][] = $this->item($variants, (int) $match[1], (int) $match[2], $match[3], $number);

                continue;
            }

            if (! preg_match('/^(name|pickup|deposit|pay|note)\s*:\s*(.*)$/i', $line, $match)) {
                $this->fail("Line $number: not understood. Send /menu for numbers.");
            }

            $field = strtolower($match[1]);
            $value = trim($match[2]);
            if ($field === 'name' || $field === 'note') {
                $draft[$field === 'name' ? 'customer_name' : 'note'] = $value === '' ? null : $value;
            } elseif ($field === 'pickup') {
                if (! $isPreOrder) {
                    $this->fail("Line $number: Pickup is only for PO.");
                }
                [$draft['pickup_date'], $draft['pickup_time']] = $this->pickup($value, $number);
            } elseif ($field === 'deposit') {
                if (! $isPreOrder) {
                    $this->fail("Line $number: Deposit is only for PO.");
                }
                if (! preg_match('/^(\d+)(?:\s+('.implode('|', $methods).'))?$/i', $value, $deposit)) {
                    $this->fail("Line $number: deposit must be an amount, optionally followed by cash, transfer or qris.");
                }
                $draft['deposit'] = (int) $deposit[1];
                $draft['deposit_method'] = isset($deposit[2]) ? strtolower($deposit[2]) : null;
                if ($draft['deposit'] > 0 && $draft['deposit_method'] === null) {
                    $this->fail("Line $number: add cash, transfer or qris after the deposit amount.");
                }
            } else {
                if ($isPreOrder) {
                    $this->fail("Line $number: Pay is only for SALE.");
                }
                $payment = strtolower($value);
                if ($payment !== 'later' && ! in_array($payment, $methods, true)) {
                    $this->fail("Line $number: payment must be cash, transfer, qris or later.");
                }
                $draft['payment'] = $payment === 'later' ? 'pay_later' : $payment;
            }
        }

        if (! $isPreOrder) {
            $draft['payment'] ??= 'pay_later';
        }
        if ($draft['items'] === []) {
            $this->fail('Add at least one item.');
        }
        if ($isPreOrder && $draft['customer_name'] === null) {
            $this->fail('Name is required for PO.');
        }
        if ($isPreOrder && $draft['pickup_date'] === null) {
            $this->fail('Pickup is required for PO.');
        }
        if ($draft['payment'] === 'pay_later' && $draft['customer_name'] === null) {
            $this->fail('Name is required when paying later.');
        }

        return $draft;
    }

    /**
     * Variants in menu order: the item at index N is menu number N + 1.
     *
     * @return Collection<int, ProductVariant>
     */
    private function menuVariants(): Collection
    {
        return ProductVariant::with('product.optionGroups.options')->orderBy('product_id')->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{variant_id: int, option_ids: list<int>, qty: int}
     */
    private function item(Collection $variants, int $qty, int $menuNumber, string $words, int $line): array
    {
        $variant = $variants->get($menuNumber - 1) ?? $this->fail("Line $line: menu number $menuNumber not found. Send /menu.");
        $names = $variant->product->optionGroups->flatMap->options
            ->map(fn (Option $option): array => [$option, mb_strtolower(preg_replace('/\s+/', ' ', trim($option->name)))]);
        $words = preg_split('/\s+/', trim($words), -1, PREG_SPLIT_NO_EMPTY);
        $optionIds = [];
        while ($words !== []) {
            // Match the longest option name the next words spell, so "Extra ice" wins over "Extra".
            $rest = mb_strtolower(implode(' ', $words));
            $matches = $names->filter(fn (array $pair): bool => $rest === $pair[1] || str_starts_with($rest, $pair[1].' '));
            $length = $matches->max(fn (array $pair): int => mb_strlen($pair[1]));
            $matches = $matches->filter(fn (array $pair): bool => mb_strlen($pair[1]) === $length);
            if ($matches->isEmpty()) {
                $this->fail("Line $line: option \"$words[0]\" not found for {$variant->label}.");
            }

            $wordCount = substr_count($matches->first()[1], ' ') + 1;
            if ($matches->count() > 1) {
                $this->fail("Line $line: option \"".implode(' ', array_slice($words, 0, $wordCount)).'" is in several groups.');
            }
            $optionIds[] = $matches->first()[0]->id;
            $words = array_slice($words, $wordCount);
        }
        $variant->line($optionIds, $qty);

        return ['variant_id' => $variant->id, 'option_ids' => $optionIds, 'qty' => $qty];
    }

    /**
     * @return array{0: string, 1: ?string} The pickup date (Y-m-d) and optional time (H:i).
     */
    private function pickup(string $value, int $line): array
    {
        $format = "Line $line: use DD-MM or DD-MM-YYYY, optionally followed by HH:MM.";
        if (! preg_match('/^(\d{1,2})-(\d{1,2})(?:-(\d{4}))?(?:\s+(\d{1,2}):(\d{2}))?$/', $value, $match)) {
            $this->fail($format);
        }

        $year = (int) (($match[3] ?? '') ?: now()->year);
        $hasTime = ($match[4] ?? '') !== '';
        if (! checkdate((int) $match[2], (int) $match[1], $year) || ($hasTime && ((int) $match[4] > 23 || (int) $match[5] > 59))) {
            $this->fail($format);
        }

        $date = sprintf('%04d-%02d-%02d', $year, $match[2], $match[1]);
        if ($date < now()->toDateString()) {
            $this->fail("Line $line: pickup date is in the past.");
        }

        return [$date, $hasTime ? sprintf('%02d:%s', $match[4], $match[5]) : null];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['message' => $message]);
    }
}
