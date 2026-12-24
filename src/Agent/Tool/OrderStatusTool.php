<?php

namespace App\Agent\Tool;

use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * Demonstrates the most common real-world use case: letting the agent
 * read from YOUR application data (here a fake in-memory "database").
 *
 * NOTE: since Step 7 this tool is NO LONGER registered on the agent
 * (see config/packages/ai.yaml) — the real CRM tools replaced it.
 * The class is kept as the teaching example used in docs/04-tools.md.
 */
#[AsTool(
    name: 'lookup_order',
    description: 'Looks up a customer order by its order number (e.g. "1002"). Returns status, items and estimated delivery as JSON.',
)]
final class OrderStatusTool
{
    private const ORDERS = [
        '1001' => ['status' => 'shipped', 'items' => ['Deep cleaning kit', 'Microfiber cloths x5'], 'eta' => '2026-12-19'],
        '1002' => ['status' => 'processing', 'items' => ['Eco detergent 5L', 'HEPA filters x2'], 'eta' => '2026-12-22'],
        '1003' => ['status' => 'delivered', 'items' => ['Mop pads 10-pack'], 'delivered_at' => '2026-12-10'],
    ];

    public function __invoke(string $orderNumber): string
    {
        $order = self::ORDERS[$orderNumber] ?? null;

        if (null === $order) {
            return \sprintf('No order found with number "%s". Known orders: %s.', $orderNumber, implode(', ', array_keys(self::ORDERS)));
        }

        return json_encode(['order_number' => $orderNumber] + $order, \JSON_THROW_ON_ERROR);
    }
}
