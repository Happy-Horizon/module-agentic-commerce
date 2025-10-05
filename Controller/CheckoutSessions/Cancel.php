<?php
namespace MaxMage\AgenticCommerce\Controller\CheckoutSessions;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;

class Cancel extends Action
{
    public function __construct(Context $context)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        $id = $request->getParam('id');

        $response = [
            'id' => $id,
            'status' => 'cancelled',
            'cancelled_at' => date('c')
        ];

        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $result->setData($response);
        $result->setHttpResponseCode(200);
        return $result;
    }
}

