<?php

namespace MaxMage\AgenticCommerce\Model\Idempotency\ResourceModel\Idempotency;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use MaxMage\AgenticCommerce\Model\Idempotency\Idempotency as Model;
use MaxMage\AgenticCommerce\Model\Idempotency\ResourceModel\Idempotency as ResourceModel;

class Collection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct()
    {
        $this->_init(Model::class, ResourceModel::class);
    }
}
