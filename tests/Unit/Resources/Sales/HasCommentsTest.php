<?php

use Bexio\BexioClient;
use Bexio\Resources\Sales\Comments\Comment;
use Bexio\Resources\Sales\Comments\Requests\CreateCommentRequest;
use Bexio\Resources\Sales\Invoices\Invoice;
use Bexio\Resources\Sales\Orders\Order;
use Bexio\Resources\Sales\Quotes\Quote;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

it('posts comments through the sales document client', function (string $class, string $type, string $input) {
    $fields = ['text' => 'Hello', 'user_id' => $input === 'string' ? 1 : 7, 'is_public' => $input === 'new'];
    $mock = new MockClient([CreateCommentRequest::class => MockResponse::make(['id' => 12, ...$fields])]);
    $client = (new BexioClient('document'))->withMockClient($mock);
    $document = $class::useClient($client);
    $document->id = 42;

    $other = new MockClient();
    $otherClient = (new BexioClient('other'))->withMockClient($other);
    $comment = match ($input) {
        'string' => 'Hello',
        'new' => new Comment(text: 'Hello', user_id: 7, is_public: true),
        'from' => Comment::from($fields),
        'attached' => Comment::from($fields)->attachClient($otherClient),
    };

    $created = $document->addComment($comment);

    expect($created->id)->toBe(12)
        ->and((fn () => $this->client())->call($created))->toBe($client);
    if ($input === 'attached') {
        expect((fn () => $this->client())->call($comment))->toBe($otherClient);
    }

    $mock->assertSentCount(1);
    $mock->assertSent(fn (Request $request): bool => $request instanceof CreateCommentRequest
        && $request->getMethod() === Method::POST
        && $request->resolveEndpoint() === "/2.0/{$type}/42/comment"
        && array_intersect_key($request->body()->all(), $fields) === $fields);
    $other->assertNothingSent();
})->with([
    [Invoice::class, 'kb_invoice', 'from'],
    [Order::class, 'kb_order', 'new'],
    [Quote::class, 'kb_offer', 'attached'],
    [Invoice::class, 'kb_invoice', 'string'],
]);

it('rejects comments on unsaved documents before sending', function () {
    $mock = new MockClient();
    $invoice = Invoice::useClient((new BexioClient('document'))->withMockClient($mock));

    expect(fn () => $invoice->addComment(new Comment('Hello')))
        ->toThrow(Exception::class, 'The resource must be saved before adding a comment.');
    $mock->assertNothingSent();
});
