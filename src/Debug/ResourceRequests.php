<?php

declare(strict_types=1);

namespace Bexio\Debug;

use Bexio\Resources\Contacts\Contacts\Contact;
use Bexio\Resources\Contacts\Contacts\Requests\SearchContactRequest;
use Bexio\Resources\Items\Items\Item;
use Bexio\Resources\Items\Items\Requests\SearchItemsRequest;
use Bexio\Resources\Sales\Invoices\Enums\InvoiceStatus;
use Bexio\Resources\Sales\Invoices\Invoice;
use Bexio\Resources\Sales\Invoices\InvoiceReminders\InvoiceReminder;
use Bexio\Resources\Sales\Invoices\InvoiceReminders\Requests\SearchInvoiceRemindersRequest;
use Bexio\Resources\Sales\Invoices\Payments\InvoicePayment;
use Bexio\Resources\Sales\Invoices\Requests\SearchInvoicesRequest;
use Bexio\Resources\Sales\Orders\Enums\OrderStatus;
use Bexio\Resources\Sales\Orders\Order;
use Bexio\Resources\Sales\Orders\Requests\SearchOrdersRequest;
use Bexio\Resources\Sales\Quotes\Enums\QuoteStatus;
use Bexio\Resources\Sales\Quotes\Quote;
use Bexio\Resources\Sales\Quotes\Requests\SearchQuotesRequest;
use Bexio\Support\Data\SearchCriteria;
use InvalidArgumentException;
use Saloon\Http\Request;

final class ResourceRequests
{
    private const TYPES = [
        'contacts' => [Contact::class, SearchContactRequest::class, null],
        'items' => [Item::class, SearchItemsRequest::class, null],
        'invoices' => [Invoice::class, SearchInvoicesRequest::class, InvoiceStatus::class],
        'orders' => [Order::class, SearchOrdersRequest::class, OrderStatus::class],
        'quotes' => [Quote::class, SearchQuotesRequest::class, QuoteStatus::class],
        'invoice-payments' => [InvoicePayment::class, null, null],
        'invoice-reminders' => [InvoiceReminder::class, SearchInvoiceRemindersRequest::class, null],
    ];

    public static function make(string $name, array $options, ?string $id = null): Request
    {
        [$type, $search, $statuses] = self::TYPES[$name] ?? throw new InvalidArgumentException(
            'Choose a resource from '.implode(', ', array_keys(self::TYPES)).' or use bexio:api.'
        );
        $parent = [];
        if (in_array($type, [InvoicePayment::class, InvoiceReminder::class], true)) {
            $parent[] = self::number($options['invoice'], '--invoice');
        } elseif ($options['invoice'] !== null) {
            throw new InvalidArgumentException('--invoice requires invoice-payments or invoice-reminders.');
        }

        if ($id !== null) {
            $id = self::number($id, 'id');

            return match ($type) {
                InvoicePayment::class => new (InvoicePayment::SHOW_REQUEST)($parent[0], $id),
                InvoiceReminder::class => new (InvoiceReminder::SHOW_REQUEST)($parent[0], $id),
                default => new ($type::SHOW_REQUEST)($id),
            };
        }

        $clauses = array_map(self::clause(...), $options['where']);
        if ($options['status'] !== null) {
            $cases = $statuses ? array_column($statuses::cases(), 'value', 'name') : [];
            $value = $cases[strtoupper($options['status'])] ?? throw new InvalidArgumentException(
                $cases ? 'Choose status '.implode(', ', array_keys($cases)) : 'Status unsupported for this resource.'
            );
            $clauses[] = ['field' => 'kb_item_status_id', 'criteria' => '=', 'value' => $value];
        }

        $query = [];
        if ($type !== InvoiceReminder::class) {
            $query['limit'] = self::number($options['limit'] ?? '10', '--limit');
            $query['offset'] = self::number($options['offset'] ?? '0', '--offset', 0);
        } elseif ($options['limit'] !== null || $options['offset'] !== null) {
            throw new InvalidArgumentException('Invoice reminders do not support pagination here.');
        }
        if ($options['order-by'] !== null) {
            if ($parent) {
                throw new InvalidArgumentException('Ordering is unsupported here.');
            }
            $query['order_by'] = $options['order-by'];
        }

        if ($clauses) {
            if (!$search) {
                throw new InvalidArgumentException('Search unsupported for this resource.');
            }
            $request = new $search(...[...$parent, $clauses]);
            $request->query()->merge($query);
            return $request;
        }

        if ($type === Contact::class) {
            $class = Contact::INDEX_REQUEST;
            $request = new $class($query['limit'], $query['offset']);
            if (isset($query['order_by'])) {
                $request->query()->add('order_by', $query['order_by']);
            }
            return $request;
        }

        if ($type === InvoiceReminder::class) {
            $class = InvoiceReminder::INDEX_REQUEST;
            return new $class($parent[0]);
        }
        if ($type === InvoicePayment::class) {
            $class = InvoicePayment::INDEX_REQUEST;
            return new $class($parent[0], $query['limit'], $query['offset']);
        }

        $class = $type::INDEX_REQUEST;
        return new $class($query['order_by'] ?? 'id', $query['limit'], $query['offset']);
    }

    private static function number(?string $input, string $name, int $minimum = 1): int
    {
        $number = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]);
        if ($number === false) {
            throw new InvalidArgumentException("$name requires an integer >= $minimum.");
        }
        return $number;
    }

    private static function clause(string $expression): array
    {
        if (!preg_match('/^(\w+)(?:=|:([^:]+):)(.*)$/sD', $expression, $matches)) {
            throw new InvalidArgumentException('Expected field=value or field:operator:value.');
        }
        $criteria = SearchCriteria::tryFrom($matches[2] ?: '=') ?? throw new InvalidArgumentException('Unknown search operator.');
        $value = match ($criteria) {
            SearchCriteria::IN, SearchCriteria::NOT_IN => explode(',', $matches[3]),
            SearchCriteria::IS_NULL, SearchCriteria::NOT_NULL => null,
            default => $matches[3],
        };

        return ['field' => $matches[1], 'criteria' => $criteria->value, 'value' => $value];
    }
}
