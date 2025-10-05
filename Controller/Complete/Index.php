<?php
namespace MaxMage\AgenticCommerce\Controller\Complete;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use MaxMage\AgenticCommerce\Controller\AbstractSpecPost;
use MaxMage\AgenticCommerce\Model\Security\RequestValidator;
use MaxMage\AgenticCommerce\Api\IdempotencyRepositoryInterface;
use MaxMage\AgenticCommerce\Model\Order\CompleteService;

/**
 * POST /checkout_sessions/{checkout_session_id}/complete
 * - Validates spec headers
 * - Idempotency replay
 * - Calls domain service to finalize the order
 * - Always echoes Idempotency-Key & Request-Id in response headers
 */
class Index extends AbstractSpecPost implements HttpPostActionInterface
{
    public function __construct(
        RequestInterface $request,
        JsonFactory $jsonFactory,
        RequestValidator $requestValidator,
        IdempotencyRepositoryInterface $idempotencyRepository,
        private readonly CompleteService $completeService
    ) {
        parent::__construct($request, $jsonFactory, $requestValidator, $idempotencyRepository);
    }

    public function execute()
    {
        // 1) Required headers + signature/timestamp/version checks
        try {
            $headers = $this->validateHeaders();
        } catch (LocalizedException $e) {
            // Even on errors we echo Idempotency-Key / Request-Id to be spec-friendly
            $result = $this->jsonFactory->create();
            $result->setHeader('Idempotency-Key', (string)($this->request->getHeader('Idempotency-Key')), true);
            $result->setHeader('Request-Id', (string)($this->request->getHeader('Request-Id')), true);
            return $result->setHttpResponseCode(400)->setData(['error' => $e->getMessage()]);
        }

        // 2) Idempotency replay if the same key was processed earlier
        if ($replay = $this->replayIfIdempotentHit($headers)) {
            return $replay;
        }

        // 3) Read inputs
        $checkoutSessionId = (string)$this->request->getParam('checkout_session_id'); // set by your custom router
        $payload           = $this->getJsonBody();

        try {
            // 4) Delegate to domain service (place order, update session state, etc.)
            //    Service MUST return the full session object per spec (incl. order info on success).
            $session = $this->completeService->complete($checkoutSessionId, $payload);

            // Spec-wise, success is 200 with the full session (status likely "completed", plus `order`)
            return $this->finalizeAndPersist($headers, 200, $session);

        } catch (\MaxMage\AgenticCommerce\Model\Session\Exception\NotReadyForPayment $e) {
            // Session missing shipping/address/in-stock etc. → not ready
            return $this->finalizeAndPersist($headers, 409, [
                'error'    => 'not_ready_for_payment',
                'messages' => [['type' => 'error', 'text' => $e->getMessage()]],
            ]);

        } catch (\MaxMage\AgenticCommerce\Model\Session\Exception\PaymentDeclined $e) {
            // Your PSP declined payment (use 402 or 400; choose one policy and keep it consistent)
            return $this->finalizeAndPersist($headers, 402, [
                'error'    => 'payment_declined',
                'messages' => [['type' => 'error', 'text' => $e->getMessage()]],
            ]);

        } catch (\MaxMage\AgenticCommerce\Model\Session\Exception\AlreadyCompleted $e) {
            // Completing twice should be idempotent; service can return same state or throw a typed exception.
            // Here we treat it as success and return the current (completed) session state.
            $session = $e->getSession();
            return $this->finalizeAndPersist($headers, 200, $session);

        } catch (LocalizedException $e) {
            // Client-side issue: bad request body/unknown session/etc.
            return $this->finalizeAndPersist($headers, 400, [
                'error'    => 'bad_request',
                'messages' => [['type' => 'error', 'text' => $e->getMessage()]],
            ]);

        } catch (\Throwable $e) {
            // Server error (don’t leak internals)
            return $this->finalizeAndPersist($headers, 500, [
                'error'    => 'internal_error'
            ]);
        }
    }
}

