<?php

namespace MaxMage\AgenticCommerce\Model\Idempotency\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Idempotency extends AbstractDb
{
    protected function _construct()
    {
        $this->_init('mm_agentic_idempotency', 'entity_id');
    }

}
