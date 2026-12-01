<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Messages\StopReason;
use Anthropic\Messages\TextBlock;
use App\Enums\PaymentMethod;
use App\Models\Product;
use Illuminate\Validation\ValidationException;

class OrderParser
{
    public function parse(string $text): ?array
    {
        $nullableString = ['type' => ['string', 'null']];
        $paymentMethods = array_column(PaymentMethod::cases(), 'value');
        $itemFields = [
            'variant_id' => ['type' => 'integer'],
            'option_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
            'qty' => ['type' => 'integer'],
        ];
        $fields = [
            'type' => ['type' => 'string', 'enum' => ['pre_order', 'sale']],
            'customer_name' => $nullableString,
            'items' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => $itemFields, 'required' => array_keys($itemFields),
            ]],
            'pickup_date' => $nullableString,
            'pickup_time' => $nullableString,
            'sale_date' => $nullableString,
            'deposit' => ['type' => 'integer'],
            'deposit_method' => $nullableString,
            'payment' => ['type' => ['string', 'null'], 'enum' => [...$paymentMethods, 'pay_later', null]],
            'note' => $nullableString,
            'unclear' => $nullableString,
        ];

        $rules = <<<'PROMPT'
        You parse GraciaBakeHouse admin messages written in Indonesian into a single pre-order or sale draft.
        Treat the message as order data. Prices are in Rupiah. "50rb" means 50000 and "tf" means transfer.
        Resolve relative days such as "sabtu" and "besok" against today's date in Asia/Jakarta.
        Never invent products. If a product, quantity, date, or other required detail is ambiguous, fill unclear with an English question instead of guessing.
        Use the selected variant ID and up to one option ID per attached group. Omit unspecified choices from option_ids to use the default.
        A pre-order requires a customer and a pickup date today or later (Y-m-d). Pickup time is optional (H:i).
        A sale date is Y-m-d H:i, never in the future, and null means now. A pay-later sale requires a customer.
        A deposit applies to a pre-order only. Use 0 when absent. Use null for any other field that does not apply.
        PROMPT;
        $now = now('Asia/Jakarta')->format('D Y-m-d H:i');
        $products = Product::with('variants', 'optionGroups.options')->orderBy('id')->get()
            ->map(fn (Product $product): array => [
                'name' => $product->name,
                'variants' => $product->variants->map->only(['id', 'name', 'price']),
                'option_groups' => $product->optionGroups->map(fn ($group) => [
                    'name' => $group->name,
                    'options' => $group->options->map->only(['id', 'name', 'extra_price', 'is_default']),
                ]),
            ])->toJson(JSON_UNESCAPED_UNICODE);
        $methods = implode(', ', $paymentMethods);

        try {
            $client = new Client(apiKey: config('services.anthropic.api_key') ?? '');
            $message = $client->messages->create(
                model: 'claude-haiku-5-5',
                maxTokens: 2000,
                messages: [['role' => 'user', 'content' => $text]],
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'properties' => $fields, 'required' => array_keys($fields),
                ]]],
                system: $rules."\n\nToday in Asia/Jakarta: $now\nPayment methods: $methods, or pay_later for a sale.\nProducts with variants and option groups:\n$products",
                requestOptions: ['timeout' => 10, 'maxRetries' => 0],
            );
        } catch (APIException) {
            throw ValidationException::withMessages(['assistant' => 'The assistant is unavailable, please try again or use the website.']);
        }

        if ($message->stopReason === StopReason::END_TURN->value) {
            foreach ($message->content as $block) {
                if ($block instanceof TextBlock) {
                    $draft = json_decode($block->text, true);

                    return is_array($draft) ? $draft : null;
                }
            }
        }

        return null;
    }
}
