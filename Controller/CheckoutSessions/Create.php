<?php
namespace MaxMage\AgenticCommerce\Controller\CheckoutSessions;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\App\RequestInterface;

class Create extends Action
{
    public function __construct(Context $context)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        $payload = json_decode($request->getContent(), true);

        $response = [
            'id' => uniqid('cs_', true),
            'status' => 'created',
            'items' => $payload['items'] ?? [],
            'currency' => $payload['currency'] ?? null,
            'customer' => $payload['customer'] ?? null,
            'shipping_address' => $payload['shipping_address'] ?? null,
            'created_at' => date('c'),
            'updated_at' => date('c')
        ];

        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $result->setData($response);
        $result->setHttpResponseCode(201);
        return $result;
    }
}

