<?php

namespace MaxMage\AgenticCommerce\Model\Order;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\Data\OrderInterface;
use MaxMage\AgenticCommerce\Api\CheckoutSessionRepositoryInterface;
use MaxMage\AgenticCommerce\Model\Session\Exception\AlreadyCompleted;
use MaxMage\AgenticCommerce\Model\Session\Exception\NotReadyForPayment;
use MaxMage\AgenticCommerce\Model\Session\Exception\PaymentDeclined;

/**
 * Finalize a checkout session:
 * - Validate readiness (address, shipping, stock)
 * - (Optionally) validate/charge payment on your rails using $payload['payment_data']
 * - Place order via QuoteManagement
 * - Return full spec-shaped session payload (status: completed, +order block)
 */
class CompleteService
{
    public function __construct(
        private readonly CheckoutSessionRepositoryInterface $sessionRepository,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly CartManagementInterface $cartManagement,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SpecBuilder $specBuilder
    ) {}

    /**
     * @param string $sessionId Public checkout session id (e.g., "cs_123")
     * @param array  $payload   Should include "payment_data" per your PSP/delegated payment
     * @return array Spec-shaped session payload (JSON-serializable array)
     * @throws AlreadyCompleted when session already finished (carries current session payload)
     * @throws NotReadyForPayment when shipping/address/stock not ready
     * @throws PaymentDeclined when PSP rejects charge (if you implement actual capture here)
     * @throws LocalizedException on generic failures
     */
    public function complete(string $sessionId, array $payload): array
    {
        // 1) Load session row and quote
        $session = $this->sessionRepository->getBySessionId($sessionId);

        if ($session->getStatus() === 'completed') {
            // Build a payload reflecting current state (already completed)
            $quote = $this->cartRepository->get($session->getQuoteId());
            $already = $this->specBuilder->buildSessionPayload(
                $sessionId,
                $quote,
                'completed',
                null // If you store order_id in session later, inject order block here
            );
            throw new AlreadyCompleted($already);
        }
        if ($session->getStatus() === 'canceled') {
            throw new LocalizedException(__('Session has been canceled.'));
        }

        $quote = $this->cartRepository->get($session->getQuoteId());

        // 2) Validate session is ready for payment (address, shipping, items in stock)
        $this->assertReadyForPayment($quote);

        // 3) Handle payment rails (optional): validate $payload['payment_data']
        //    If declined, throw new PaymentDeclined(__('Payment was declined.'));
        //    If using delegated payment, you may skip capture and just place the order.

        // 4) Normalize checkout mode & totals before placement
        if ($quote->getCustomerId()) {
            $quote->setCustomerIsGuest(false);
            $quote->setCheckoutMethod('customer');
        } else {
            $quote->setCustomerIsGuest(true);
            $quote->setCheckoutMethod('guest');
        }
        $quote->collectTotals();
        $this->cartRepository->save($quote);

        // 5) Place order
        $orderId = $this->cartManagement->placeOrder((int)$quote->getId());
        if (!$orderId) {
            throw new LocalizedException(__('Could not place order.'));
        }

        // 6) Mark session completed
        $this->sessionRepository->markCompleted($session);

        // 7) Load order to build "order" block for spec
        $order = $this->orderRepository->get((int)$orderId);
        $orderBlock = $this->buildOrderBlock($order);

        // 8) Build final spec payload
        return $this->specBuilder->buildSessionPayload(
            $sessionId,
            $quote,
            'completed',
            $orderBlock
        );
    }

    /**
     * Basic readiness gates matching the spec idea of "ready_for_payment".
     * Add stricter checks based on your store rules.
     */
    private function assertReadyForPayment(\Magento\Quote\Api\Data\CartInterface $quote): void
    {
        if ((int)$quote->getItemsCount() <= 0) {
            throw new NotReadyForPayment(__('Cart is empty.'));
        }

        if (!$quote->isVirtual()) {
            $ship = $quote->getShippingAddress();

            // Must have minimal address info (tune to your spec mapping)
            if (!$ship->getCountryId() || !$ship->getPostcode() || !$ship->getCity()) {
                throw new NotReadyForPayment(__('Shipping address is incomplete.'));
            }

            // Must have a selected shipping method
            if (!$ship->getShippingMethod()) {
                // Try to collect rates and select the only rate if single option
                $ship->setCollectShippingRates(true);
                $quote->collectTotals();
                $rates = $ship->getAllShippingRates();
                if (count($rates) === 1) {
                    $rate = current($rates);
                    $ship->setShippingMethod($rate->getCarrierCode() . '_' . $rate->getMethod());
                }
                if (!$ship->getShippingMethod()) {
                    throw new NotReadyForPayment(__('No shipping method selected.'));
                }
            }
        }

        // If you want to hard-check salability, integrate MSI or stock service here.
        // Example (pseudo): foreach item ensure qty available; otherwise throw NotReadyForPayment.
    }

    /**
     * Build the spec "order" block from a Magento Order.
     */
    private function buildOrderBlock(OrderInterface $order): array
    {
        return [
            'id'         => (string)$order->getEntityId(),   // internal id
            'reference'  => (string)$order->getIncrementId(),// public order number
            'created_at' => $order->getCreatedAt() ? gmdate('c', strtotime($order->getCreatedAt())) : gmdate('c'),
            // Add more fields as your spec implementation requires (links, totals snapshot, etc.)
        ];
    }
}
