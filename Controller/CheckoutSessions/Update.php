<?php
namespace MaxMage\AgenticCommerce\Controller\CheckoutSessions;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;

class Update extends Action
{
    public function __construct(Context $context)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        $id = $request->getParam('id');
        $payload = json_decode($request->getContent(), true);

        $response = [
            'id' => $id,
            'status' => 'updated',
            'items' => $payload['items'] ?? [],
            'currency' => $payload['currency'] ?? null,
            'customer' => $payload['customer'] ?? null,
            'shipping_address' => $payload['shipping_address'] ?? null,
            'updated_at' => date('c')
        ];

        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $result->setData($response);
        $result->setHttpResponseCode(200);
        return $result;
    }
}

