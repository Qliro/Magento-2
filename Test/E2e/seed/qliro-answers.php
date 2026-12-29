<?php
/**
 * Seeds answers the Qliro sandbox does not give on demand, and reads what the module made of them.
 *
 * Usage, inside the Magento container:
 *   php var/qliro-answers.php refused
 *       a guest cart whose purchase Qliro refused before the store had an order, needs the fixture
 *       module QliroE2e_HeldStatus
 *   php var/qliro-answers.php cart --quote=ID
 *       the orders placed from a cart, and what is left of it
 *   php var/qliro-answers.php delivery --cart=MASK --integration=unifaun|ingrid --price=N
 *       places the order of a guest cart whose Qliro order charges N for the delivery
 *   php var/qliro-answers.php age-lock --cart=MASK --minutes=N
 *       makes the payment lock of a guest cart N minutes old
 *   php var/qliro-answers.php link --reference=REF
 *       the Qliro order and the Magento order of a merchant reference
 *   php var/qliro-answers.php settings --integration=unifaun|ingrid|none
 *       turns one delivery integration on, and the others off
 *
 * Prints one JSON object.
 */
declare(strict_types=1);

use Magento\Framework\App\Bootstrap;

require '/var/www/html/app/bootstrap.php';

$command = $argv[1] ?? '';
$options = [];

foreach (array_slice($argv, 2) as $argument) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $argument, $match)) {
        $options[$match[1]] = $match[2];
    }
}

$om = Bootstrap::create(BP, [])->getObjectManager();
$om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');
$storeManager = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
$store = $storeManager->getStore(1);
$storeManager->setCurrentStore($store);

$quoteRepository = $om->get(\Magento\Quote\Api\CartRepositoryInterface::class);
$linkRepository = $om->get(\Qliro\QliroOne\Api\LinkRepositoryInterface::class);
$mapper = $om->get(\Qliro\QliroOne\Model\ContainerMapper::class);
$resource = $om->get(\Magento\Framework\App\ResourceConnection::class);

$address = [
    'firstname' => 'Qliro', 'lastname' => 'Tester', 'street' => ['Testgatan 1'], 'city' => 'Stockholm',
    'country_id' => 'SE', 'postcode' => '11122', 'telephone' => '0700000000', 'email' => 'qliro.e2e@example.com',
];

$cartId = static fn (): int => $om->get(\Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface::class)
    ->execute($options['cart']);

$fill = static function ($quote, string $method) use ($address, $quoteRepository) {
    $quote->getBillingAddress()->addData($address);
    $quote->getShippingAddress()->addData($address);
    $quote->getShippingAddress()->setCollectShippingRates(true)->setShippingMethod($method);
    $quote->setCheckoutMethod('guest')->setCustomerIsGuest(true)->setCustomerEmail($address['email']);
    $quote->setTotalsCollectedFlag(false)->collectTotals();
    $quoteRepository->save($quote);
    $quote = $quoteRepository->get((int)$quote->getId());
    $quote->getPayment()->importData(['method' => 'qliroone']);
    $quote->setTotalsCollectedFlag(false)->collectTotals();
    $quoteRepository->save($quote);

    return $quote;
};

$qliroOrder = static function ($link, $quote, string $status, ?float $delivery = null) use ($om, $mapper) {
    $items = [];
    foreach ($om->create(\Qliro\QliroOne\Model\QliroOrder\Builder\OrderItemsBuilder::class)
        ->setQuote($quote)->create() as $item) {
        $items[] = $mapper->toArray($item);
    }

    if ($delivery !== null) {
        $items[] = [
            'MerchantReference' => 'delivery', 'Description' => 'Delivery', 'Type' => 'Shipping', 'Quantity' => 1,
            'PricePerItemIncVat' => $delivery, 'PricePerItemExVat' => $delivery, 'VatRate' => 0,
        ];
    }

    return $mapper->fromArray(
        [
            'OrderId' => (int)$link->getQliroOrderId(),
            'MerchantReference' => $link->getReference(),
            'CustomerCheckoutStatus' => $status,
            'Currency' => $quote->getQuoteCurrencyCode(),
            'Country' => 'SE',
            'PaymentMethod' => ['PaymentMethodName' => 'QLIRO_CARD', 'PaymentTypeCode' => 'CARD'],
            'OrderItems' => $items,
        ],
        \Qliro\QliroOne\Api\Data\QliroOrderInterface::class
    );
};

switch ($command) {
    case 'refused':
        $quote = $om->create(\Magento\Quote\Model\Quote::class);
        $quote->setStore($store);
        $quote->setCurrency();
        $quote->addProduct(
            $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->get('QLIRO-E2E-PRODUCT'),
            1
        );
        $quote = $fill($quote, 'flatrate_flatrate');
        $om->get(\Magento\Quote\Model\QuoteIdMaskFactory::class)->create()
            ->setQuoteId((int)$quote->getId())->save();
        $link = $om->create(\Qliro\QliroOne\Model\Link::class);
        $link->setQuoteId((int)$quote->getId())->setQliroOrderId(600000000 + (int)$quote->getId() % 90000000)
            ->setReference('e2e-refused-' . $quote->getId())->setQliroOrderStatus('InProcess')
            ->setQuoteSnapshot('e2e')->setIsActive(1);
        $linkRepository->save($link);
        $resource->getConnection()->update(
            $resource->getTableName('qliroone_link'),
            ['created_at' => gmdate('Y-m-d H:i:s', time() - 60)],
            ['link_id = ?' => $link->getId()]
        );

        $folder = '/var/www/html/var/qliro-e2e-status';
        is_dir($folder) || mkdir($folder);
        file_put_contents(
            $folder . '/' . $link->getQliroOrderId(),
            json_encode($mapper->toArray($qliroOrder($link, $quote, 'Refused')))
        );
        $result = ['qliroOrderId' => (int)$link->getQliroOrderId(), 'quoteId' => (int)$quote->getId()];
        break;

    case 'cart':
        $connection = $resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()->from($resource->getTableName('quote'), ['is_active', 'items_count'])
                ->where('entity_id = ?', $options['quote'])
        );
        $result = [
            'orders' => $connection->fetchCol(
                $connection->select()->from($resource->getTableName('sales_order'), 'state')
                    ->where('quote_id = ?', $options['quote'])
            ),
            'isActive' => (bool)$row['is_active'],
            'items' => (int)$row['items_count'],
        ];
        break;

    case 'delivery':
        $method = 'qliro' . $options['integration'];
        $quote = $fill($quoteRepository->get($cartId()), $method . '_' . $method);
        $link = $linkRepository->getByQuoteId((int)$quote->getId());
        $cartPrice = (float)$quote->getShippingAddress()->getShippingInclTax();
        $placeOrder = $om->create(\Qliro\QliroOne\Model\Management\PlaceOrder::class);
        $placeOrder->setQuote($quote);
        $order = $placeOrder->execute(
            $qliroOrder($link, $quote, 'Completed', (float)$options['price']),
            \Magento\Sales\Model\Order::STATE_PENDING_PAYMENT
        );
        $order = $om->create(\Magento\Sales\Model\Order::class)->load($order->getId());
        $result = [
            'cartPrice' => $cartPrice,
            'orderPrice' => (float)$order->getShippingInclTax(),
            'subtotal' => (float)$order->getSubtotalInclTax() + (float)$order->getDiscountAmount(),
            'grandTotal' => (float)$order->getGrandTotal(),
        ];
        break;

    case 'age-lock':
        $link = $linkRepository->getByQuoteId($cartId());
        $link->setLockedAt(gmdate('Y-m-d H:i:s', time() - 60 * (int)$options['minutes']));
        $linkRepository->save($link);
        $result = ['locked' => $link->getIsLocked()];
        break;

    case 'link':
        $link = $linkRepository->getByReference($options['reference'], false);
        $result = ['qliroOrderId' => (int)$link->getQliroOrderId(), 'orderId' => (int)$link->getOrderId()];
        break;

    case 'settings':
        $writer = $om->get(\Magento\Framework\App\Config\Storage\WriterInterface::class);
        foreach (['unifaun', 'ingrid'] as $integration) {
            $writer->save(
                'payment/qliroone/' . $integration . '/enable',
                (int)($options['integration'] === $integration)
            );
        }
        $om->get(\Magento\Framework\App\Cache\Manager::class)->clean(['config', 'full_page']);
        $result = ['integration' => $options['integration']];
        break;

    default:
        fwrite(STDERR, "Unknown command, see the usage at the top of this file\n");
        exit(1);
}

echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;
