<?php
namespace MaxMage\AgenticCommerce\Model\Quote;

use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\ObjectManager;

class QuoteService
{
    /**
     * Required fields for quote creation
     */
    public const REQUIRED_FIELDS = [
        'items',
        'currency',
        'customer',
        'shipping_address'
    ];

    /**
     * Magento required address fields for mapping.
     */
    public const MAGENTO_ADDRESS_FIELDS = [
        'firstname',
        'lastname',
        'street',
        'city',
        'country_id',
        'postcode',
        'telephone',
        'email'
    ];

    public function __construct(
        protected QuoteFactory $quoteFactory,
        protected CartRepositoryInterface $cartRepository,
        protected CustomerRepositoryInterface $customerRepository,
        protected ProductRepositoryInterface $productRepository,
        protected StoreManagerInterface $storeManager,
        protected \Magento\Quote\Model\QuoteIdMaskFactory $quoteIdMaskFactory,
        protected \Magento\Quote\Api\GuestShippingMethodManagementInterface $guestShippingMethodManagement,
        protected \Magento\Quote\Api\ShippingMethodManagementInterface $shippingMethodManagement
    ) {}

    /**
     * Create a new quote from request data.
     * Validates input, builds quote, assigns customer, items, addresses, currency, totals, and returns response.
     *
     * @param array $requestData The incoming request data for quote creation.
     * @return array The API response containing quote details or error.
     */
    public function createQuote(array $requestData): array
    {
        $validated = $this->validateRequestData($requestData);
        if (!$validated['success']) {
            return $this->errorResponse($validated['message']);
        }

        try {
            $quote = $this->initQuote($requestData);
            $shipping = $requestData['shipping_address'] ?? [];
            $billing = $requestData['billing_address'] ?? $shipping;
            $this->assignCustomer($quote, $requestData['customer'], $shipping, $billing);
            $this->addItemsToQuote($quote, $requestData['items']);
            $this->assignAddresses($quote, $shipping, $billing);
            $quote->setQuoteCurrencyCode($requestData['currency']);
            $this->collectAndSaveQuote($quote);
            // Only after quote is saved, collect shipping methods
            $isGuest = true; // Always guest in current implementation
            $availableShippingMethods = $this->getAvailableShippingMethodsApi($quote, $isGuest);
            return $this->prepareResponse($quote, $availableShippingMethods);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage());
        }
    }

    /**
     * Initialize a new quote object for the current store.
     *
     * @param array $requestData The incoming request data.
     * @return \Magento\Quote\Model\Quote The initialized quote object.
     */
    protected function initQuote(array $requestData)
    {
        $store = $this->storeManager->getStore();
        $quote = $this->quoteFactory->create();
        $quote->setStore($store);
        return $quote;
    }

    /**
     * Assign guest customer to the quote using email from customer, shipping, or billing.
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @param array $customerData The customer data from request.
     * @param array $shipping Shipping address data.
     * @param array $billing Billing address data.
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    protected function assignCustomer($quote, array $customerData, array $shipping, array $billing): void
    {
        $guestEmail = $customerData['email'] ?? $shipping['email'] ?? $billing['email'] ?? null;
        if (!$guestEmail) {
            throw new \Magento\Framework\Exception\LocalizedException(
                __('Guest quotes require an "email" in customer, shipping, or billing address.')
            );
        }
        $quote->setCustomerIsGuest(true);
        $quote->setCustomerEmail($guestEmail);
    }

    /**
     * Add products to the quote by SKU and quantity.
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @param array $items The items array from request.
     * @return void
     */
    protected function addItemsToQuote($quote, array $items)
    {
        foreach ($items as $item) {
            $sku = $item['product_id'] ?? null;
            $qty = $item['quantity'] ?? 1;
            if ($sku) {
                $product = $this->productRepository->get($sku);
                $quote->addProduct($product, intval($qty));
            }
        }
    }

    /**
     * Map incoming address data to Magento's required address format.
     * No default values are set; only fields present in input are mapped.
     *
     * @param array $input Incoming address data (OpenAI Commerce spec).
     * @return array Magento-compatible address data.
     */
    protected function mapAddressData(array $input): array
    {
        $mapped = [];
        foreach (self::MAGENTO_ADDRESS_FIELDS as $field) {
            switch ($field) {
                case 'street':
                    $mapped['street'] = isset($input['line1']) ? [$input['line1']] : (isset($input['street']) ? [$input['street']] : []);
                    break;
                case 'country_id':
                    if (isset($input['country'])) {
                        $mapped['country_id'] = $input['country'];
                    }
                    break;
                case 'postcode':
                    if (isset($input['postal_code'])) {
                        $mapped['postcode'] = $input['postal_code'];
                    } elseif (isset($input['postcode'])) {
                        $mapped['postcode'] = $input['postcode'];
                    }
                    break;
                default:
                    if (isset($input[$field])) {
                        $mapped[$field] = $input[$field];
                    }
                    break;
            }
        }
        return $mapped;
    }

    /**
     * Assign shipping and billing addresses to the quote.
     * Maps incoming data to Magento format before assignment.
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @param array $shipping Shipping address data.
     * @param array $billing Billing address data.
     * @return void
     */
    protected function assignAddresses($quote, array $shipping, array $billing)
    {
        $shippingAddress = $quote->getShippingAddress();
        $shippingAddress->addData($this->mapAddressData($shipping));
        $shippingAddress->setCollectShippingRates(true);
        $shippingAddress->setShippingMethod('flatrate_flatrate'); // Example method
        $shippingAddress->setShippingDescription('Flat Rate');
        $billingAddress = $quote->getBillingAddress();
        $billingAddress->addData($this->mapAddressData($billing));
    }


    /**
     * Collect totals and save the quote to the repository.
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @return void
     */
    protected function collectAndSaveQuote($quote)
    {
        $quote->collectTotals();
        $this->cartRepository->save($quote);
    }

    /**
     * Fetch available shipping methods for the quote using safe API approach.
     * Only include fields that exist on the shipping method object.
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @param bool $isGuest True if guest quote, false if customer quote.
     * @return array List of available shipping methods.
     */
    protected function getAvailableShippingMethodsApi($quote, bool $isGuest = true): array
    {
        $shippingMethods = [];
        if ($isGuest) {
            $mask = $this->quoteIdMaskFactory->create()->load($quote->getId(), 'quote_id');
            if (!$mask->getId()) {
                $mask->setQuoteId($quote->getId());
                $mask->save();
            }
            $apiList = $this->guestShippingMethodManagement->getList($mask->getMaskedId());
        } else {
            $apiList = $this->shippingMethodManagement->getList((int)$quote->getId());
        }
        foreach ($apiList as $method) {
            $entry = [];
            if (method_exists($method, 'getCarrierCode')) {
                $entry['carrier_code'] = $method->getCarrierCode();
            }
            if (method_exists($method, 'getCarrierTitle')) {
                $entry['carrier_title'] = $method->getCarrierTitle();
            }
            if (method_exists($method, 'getMethodCode')) {
                $entry['method_code'] = $method->getMethodCode();
            }
            if (method_exists($method, 'getMethodTitle')) {
                $entry['method_title'] = $method->getMethodTitle();
            }
            if (method_exists($method, 'getAmount')) {
                $entry['amount'] = (float)$method->getAmount();
            }
            if (method_exists($method, 'getAmountInclTax')) {
                $entry['amount_incl_tax'] = (float)$method->getAmountInclTax();
            }
            $entry['available'] = true;
            $shippingMethods[] = $entry;
        }
        return $shippingMethods;
    }

    /**
     * Prepare the API response strictly according to the OpenAI Commerce Checkout spec.
     * @see https://developers.openai.com/commerce/specs/checkout
     *
     * @param \Magento\Quote\Model\Quote $quote The quote object.
     * @param array $availableShippingMethods List of available shipping methods.
     * @return array The API response.
     */
    protected function prepareResponse($quote, $availableShippingMethods)
    {
        $shippingAddress = $quote->getShippingAddress();
        $billingAddress = $quote->getBillingAddress();
        return [
            'id' => (string)$quote->getId(),
            'object' => 'checkout_session',
            'status' => 'created',
            'items' => array_map(function($item) {
                return [
                    'product_id' => $item->getSku(),
                    'quantity' => (int)$item->getQty(),
                    'price' => (float)$item->getPrice(),
                    'name' => $item->getName(),
                ];
            }, $quote->getAllItems()),
            'currency' => $quote->getQuoteCurrencyCode(),
            'customer' => [
                'email' => $quote->getCustomerEmail(),
            ],
            'shipping_address' => [
                'line1' => $shippingAddress->getStreetLine(1),
                'city' => $shippingAddress->getCity(),
                'country' => $shippingAddress->getCountryId(),
                'postal_code' => $shippingAddress->getPostcode(),
                'email' => $shippingAddress->getEmail(),
                'firstname' => $shippingAddress->getFirstname(),
                'lastname' => $shippingAddress->getLastname(),
                'telephone' => $shippingAddress->getTelephone(),
            ],
            'billing_address' => [
                'line1' => $billingAddress->getStreetLine(1),
                'city' => $billingAddress->getCity(),
                'country' => $billingAddress->getCountryId(),
                'postal_code' => $billingAddress->getPostcode(),
                'email' => $billingAddress->getEmail(),
                'firstname' => $billingAddress->getFirstname(),
                'lastname' => $billingAddress->getLastname(),
                'telephone' => $billingAddress->getTelephone(),
            ],
            'subtotal' => (float)$quote->getSubtotal(),
            'shipping_cost' => (float)$shippingAddress->getShippingAmount(),
            'tax' => (float)$shippingAddress->getTaxAmount(),
            'total' => (float)$quote->getGrandTotal(),
            'created_at' => $quote->getCreatedAt(),
            'updated_at' => $quote->getUpdatedAt(),
            'available_shipping_methods' => $availableShippingMethods,
        ];
    }


    /**
     * Prepare error response for API.
     *
     * @param string $message Error message.
     * @return array Error response array.
     */
    protected function errorResponse(string $message): array
    {
        return [
            'error' => true,
            'message' => $message
        ];
    }

    /**
     * Validate request data for required fields.
     *
     * @param array $data Incoming request data.
     * @return array ['success' => bool, 'message' => string]
     */
    protected function validateRequestData(array $data): array
    {
        foreach (self::REQUIRED_FIELDS as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                return [
                    'success' => false,
                    'message' => "Missing or empty required field: $field"
                ];
            }
        }
        return ['success' => true];
    }
}
