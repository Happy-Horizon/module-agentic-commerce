<?php
namespace MaxMage\AgenticCommerce\Controller\Index;

use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use MaxMage\AgenticCommerce\Controller\AbstractSpecPost;
use MaxMage\AgenticCommerce\Model\Quote\QuoteService;

class Index extends AbstractSpecPost
{
    public function __construct(
        \Magento\Framework\App\RequestInterface                          $request,
        \Magento\Framework\Controller\Result\JsonFactory                 $jsonFactory,
        \MaxMage\AgenticCommerce\Model\Security\RequestValidator         $validator,
        \MaxMage\AgenticCommerce\Model\Idempotency\IdempotencyRepository $idempotencyRepository,
        protected QuoteService                                           $quoteService
    ) {
        parent::__construct($request, $jsonFactory, $validator, $idempotencyRepository);
    }

    public function execute()
    {
        try {
            $headers = $this->validateHeaders();
            if ($hit = $this->replayIfIdempotentHit($headers)) {
                return $hit;
            }
            $payload = $this->getJsonBody();
            $session = $this->quoteService->createQuote($payload); // return full spec session object
            $body = ['id' => $session['id']] + $session; // ensure id present

            return $this->finalizeAndPersist($headers, 201, $body);
        } catch (LocalizedException $e) {
            // 400 for client errors; echo headers even on errors
            $headers = \MaxMage\AgenticCommerce\Model\Security\SpecHeaders::fromRequest($this->request);
            return $this->finalizeAndPersist($headers, 400, ['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $headers = \MaxMage\AgenticCommerce\Model\Security\SpecHeaders::fromRequest($this->request);
            return $this->finalizeAndPersist($headers, 500, ['error' => 'internal_error']);
        }
    }
}
