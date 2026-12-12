<?php

namespace Tests\Feature;

use App\Services\FirestoreStore;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class SupplierEmailTest extends TestCase
{
    public function test_campaign_sends_individual_messages_to_all_suppliers(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'stockroom@sender.test']);
        $suppliers = [
            ['id' => 'supplier-1', 'name' => 'North Supply', 'email' => 'north@example.test'],
            ['id' => 'supplier-2', 'name' => 'South Supply', 'email' => 'south@example.test'],
        ];
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->once()->with('suppliers')->andReturn($suppliers);
        $this->app->instance(FirestoreStore::class, $firestore);

        Mail::shouldReceive('raw')
            ->twice()
            ->withArgs(function (string $body, callable $configure): bool {
                $message = Mockery::mock();
                $message->shouldReceive('to')->once()->andReturnSelf();
                $message->shouldReceive('subject')->once()->with('Schedule update')->andReturnSelf();
                $configure($message);

                return $body === 'Our warehouse schedule has changed.';
            });

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('suppliers.email'), [
                'send_to_all' => '1',
                'subject' => 'Schedule update',
                'body' => 'Our warehouse schedule has changed.',
            ])
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('success', 'Email sent to 2 supplier(s).');
    }

    public function test_campaign_replies_go_to_signed_in_member_email(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'stockroom@sender.test']);
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->once()->with('suppliers')->andReturn([
            ['id' => 'supplier-1', 'name' => 'North Supply', 'email' => 'north@example.test'],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        Mail::shouldReceive('raw')
            ->once()
            ->withArgs(function (string $body, callable $configure): bool {
                $message = Mockery::mock();
                $message->shouldReceive('to')->once()->andReturnSelf();
                $message->shouldReceive('subject')->once()->andReturnSelf();
                $message->shouldReceive('replyTo')->once()
                    ->with('officer@ics-member.test', 'ICS Officer')->andReturnSelf();
                $configure($message);

                return true;
            });

        $this->withSession(['onepass_user' => ['sub' => 'member-1', 'name' => 'ICS Officer', 'email' => 'officer@ics-member.test']])
            ->post(route('suppliers.email'), [
                'send_to_all' => '1',
                'subject' => 'Schedule update',
                'body' => 'Our warehouse schedule has changed.',
            ])
            ->assertSessionHas('success', 'Email sent to 1 supplier(s).');
    }

    public function test_campaign_refuses_placeholder_from_address(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'hello@example.com']);
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([
            ['id' => 'supplier-1', 'name' => 'North Supply', 'email' => 'north@example.test'],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        Mail::shouldReceive('raw')->never();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('suppliers.email'), [
                'send_to_all' => '1',
                'subject' => 'Schedule update',
                'body' => 'Our warehouse schedule has changed.',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_campaign_refuses_resend_without_api_key(): void
    {
        config([
            'mail.default' => 'resend',
            'mail.from.address' => 'stockroom@sender.test',
            'services.resend.key' => null,
        ]);
        $firestore = Mockery::mock(FirestoreStore::class);
        $firestore->shouldReceive('all')->with('suppliers')->andReturn([
            ['id' => 'supplier-1', 'name' => 'North Supply', 'email' => 'north@example.test'],
        ]);
        $this->app->instance(FirestoreStore::class, $firestore);

        Mail::shouldReceive('raw')->never();

        $this->withSession(['onepass_user' => ['sub' => 'member-1']])
            ->post(route('suppliers.email'), [
                'send_to_all' => '1',
                'subject' => 'Schedule update',
                'body' => 'Our warehouse schedule has changed.',
            ])
            ->assertSessionHasErrors('email');
    }
}
