<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\PreOrder;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Services\OrderParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, OrderParser $parser): Response
    {
        $secret = (string) config('services.telegram.webhook_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $sender = $request->input('message.from.id');
        $chat = $request->input('message.chat.id');
        $text = $request->input('message.text');
        if (! is_int($sender) || ! in_array((string) $sender, config('services.telegram.admin_ids'), true)
            || ! is_int($chat) || ! is_string($text) || trim($text) === '') {
            return response('');
        }

        $key = "telegram:draft:$chat";
        Cache::lock("$key:lock", 45)->block(20, function () use ($key, $chat, $text, $parser): void {
            try {
                $reply = $this->respond($key, trim($text), $parser);
            } catch (ValidationException $exception) {
                $reply = implode("\n", array_merge(...array_values($exception->errors())));
            }

            $token = config('services.telegram.bot_token');
            try {
                $response = Http::timeout(5)->post("https://api.telegram.org/bot$token/sendMessage", [
                    'chat_id' => $chat,
                    'text' => $reply,
                ]);
                if (! $response->successful() || $response->json('ok') !== true) {
                    report('Telegram rejected a bot reply.');
                }
            } catch (ConnectionException) {
                report('Could not connect to Telegram to send a bot reply.');
            }
        });

        return response('');
    }

    private function respond(string $key, string $text, OrderParser $parser): string
    {
        $command = strtoupper($text);
        if ($command === '/MENU' || $command === '/START') {
            return $parser->menu();
        }

        $draft = Cache::get($key);
        if ($command === 'CANCEL') {
            Cache::forget($key);

            return 'Draft discarded.';
        }

        if ($command === 'OK') {
            if ($draft === null) {
                return 'No draft to save.';
            }

            if ($draft['choices'] !== []) {
                return $this->customerChoices($draft);
            }

            $order = $this->save($draft);
            Cache::forget($key);

            return $order instanceof PreOrder
                ? "Saved: Pre-order #{$order->id}\n".route('pre-orders.show', $order)
                : "Saved: Sale #{$order->id}\n".route('sales.show', $order);
        }

        if ($draft !== null && $draft['choices'] !== [] && ($command === 'NEW' || ctype_digit($text))) {
            $choice = $draft['choices'][(int) $text - 1] ?? null;
            if ($command !== 'NEW' && $choice === null) {
                return $this->customerChoices($draft);
            }

            $draft['customer_id'] = $choice['id'] ?? null;
            $draft['customer_label'] = $choice['name'] ?? $draft['customer_name'];
            $draft['choices'] = [];
        } else {
            Cache::forget($key);
            $draft = $parser->parse($text);
            if ($draft === null) {
                return implode("\n", [
                    'Send an order in this format. Numbers come from /menu.',
                    '',
                    'PO', 'Name: Bu Ani', 'Pickup: 06-12 10:00', '2x 1 Low', 'Deposit: 50000 transfer', 'Note: optional',
                    '',
                    'SALE', '2x 3', 'Pay: cash, transfer, qris or later',
                ]);
            }

            $draft = $this->prepare($draft);
        }

        $reply = $draft['choices'] === [] ? $this->summary($draft) : $this->customerChoices($draft);
        Cache::put($key, $draft, $draft['expires_at']);

        return $reply;
    }

    private function prepare(array $draft): array
    {
        $methods = array_column(PaymentMethod::cases(), 'value');
        $draft = validator($draft, [
            'type' => 'required|in:pre_order,sale',
            'customer_name' => 'nullable|string|max:255',
            'items' => 'required|array',
            'items.*.variant_id' => 'required|integer',
            'items.*.option_ids' => 'present|array',
            'items.*.option_ids.*' => 'required|integer|min:1',
            'items.*.qty' => 'required|integer|min:1|max:100000',
            'pickup_date' => 'required_if:type,pre_order|nullable|date_format:Y-m-d',
            'pickup_time' => 'nullable|date_format:H:i',
            'sale_date' => 'nullable|date_format:Y-m-d H:i',
            'deposit' => 'required|integer|min:0',
            'deposit_method' => 'nullable|in:'.implode(',', $methods),
            'payment' => 'nullable|in:'.implode(',', [...$methods, 'pay_later']),
            'note' => 'nullable|string|max:255',
        ])->validate();

        $name = trim($draft['customer_name'] ?? '');
        $draft['customer_name'] = $name === '' ? null : $name;
        $draft['customer_label'] = $draft['customer_name'];
        $draft['customer_id'] = null;
        $draft['choices'] = [];
        [, $lines] = ProductVariant::cartLines($draft['items']);
        $draft['cart'] = array_map(fn (array $line) => [
            'variant_id' => $line['product_variant_id'], 'option_ids' => $line['option_ids'], 'qty' => $line['qty'],
        ], $lines);
        $draft['expires_at'] = now()->addMinutes(15);
        $draft['sale_date'] ??= now()->format('Y-m-d H:i');

        if ($name !== '') {
            $matches = Customer::whereLike('name', '%'.$name.'%')->orderBy('name')->orderBy('id')->get(['id', 'name', 'phone']);
            $customer = $matches->first(fn (Customer $customer): bool => mb_strtolower($customer->name) === mb_strtolower($name));
            $customer ??= $matches->count() === 1 ? $matches->first() : null;

            if ($customer !== null) {
                $draft['customer_id'] = $customer->id;
                $draft['customer_label'] = $customer->name;
            } else {
                $draft['choices'] = $matches->toArray();
            }
        }

        return $draft;
    }

    private function customerChoices(array $draft): string
    {
        $lines = ['Several customers match "'.$draft['customer_name'].'":'];
        foreach ($draft['choices'] as $index => $customer) {
            $lines[] = ($index + 1).'. '.$customer['name'].($customer['phone'] ? ' · '.$customer['phone'] : '');
        }
        $lines[] = 'Reply with a number, or NEW to add a new customer.';

        return implode("\n", $lines);
    }

    private function summary(array $draft): string
    {
        $isPreOrder = $draft['type'] === 'pre_order';
        $name = $draft['customer_label'];
        $lines = [$isPreOrder ? 'Pre-order draft' : 'Sale draft'];
        $lines[] = 'Customer: '.($name ?? 'None').($name !== null && $draft['customer_id'] === null ? ' (new customer)' : '');
        $lines[] = $isPreOrder
            ? 'Pickup: '.Carbon::parse($draft['pickup_date'])->format('D j M Y').(isset($draft['pickup_time']) ? ', '.$draft['pickup_time'] : '')
            : 'Sale date: '.Carbon::parse($draft['sale_date'])->format('D j M Y, H:i');

        [, $items] = ProductVariant::cartLines($draft['cart']);
        $total = 0;
        foreach ($items as $item) {
            $subtotal = $item['price'] * $item['qty'];
            $total += $subtotal;
            $options = $item['options'] ? " ({$item['options']})" : '';
            $lines[] = "- {$item['qty']} × {$item['product_name']}{$options}  ".idr($subtotal);
        }

        $payment = PaymentMethod::tryFrom($draft['payment'] ?? '');
        $depositMethod = PaymentMethod::tryFrom($draft['deposit_method'] ?? '');
        $lines[] = 'Total '.idr($total).($isPreOrder
            ? ' · Deposit '.idr($draft['deposit']).($depositMethod ? ' ('.$depositMethod->label().')' : '').' · Balance '.idr($total - $draft['deposit'])
            : ' · '.($payment ? 'Paid ('.$payment->label().')' : 'Pay later'));
        if (filled($draft['note'] ?? null)) {
            $lines[] = 'Note: '.$draft['note'];
        }
        $lines[] = 'Reply OK to save or CANCEL to discard.';

        return implode("\n", $lines);
    }

    private function save(array $draft): PreOrder|Sale
    {
        return DB::transaction(function () use ($draft): PreOrder|Sale {
            $customerId = $draft['customer_id'];
            if ($customerId === null && $draft['customer_name'] !== null) {
                $customerId = Customer::create(['name' => $draft['customer_name']])->id;
            }

            return $draft['type'] === 'pre_order'
                ? PreOrder::place($customerId ?? 0, $draft['cart'], $draft['pickup_date'], $draft['pickup_time'] ?? null,
                    $draft['note'] ?? null, $draft['deposit'], $draft['deposit_method'] ?? null)
                : Sale::checkout($draft['cart'], $draft['sale_date'],
                    PaymentMethod::tryFrom($draft['payment'] ?? '')?->value, $draft['note'] ?? null, $customerId);
        }, 3);
    }
}
