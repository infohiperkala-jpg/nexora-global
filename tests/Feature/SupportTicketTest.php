<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_create_ticket_and_view_conversation(): void
    {
        $customer = User::query()->create(['name' => 'Ticket Customer', 'email' => 'ticket-customer@example.test', 'password' => 'password']);
        $response = $this->actingAs($customer)->post(route('account.tickets.store'), [
            'subject' => 'Order delivery question', 'category' => 'order',
            'priority' => 'normal', 'message' => 'Please update me about this order.',
        ]);

        $ticket = SupportTicket::query()->firstOrFail();
        $response->assertRedirect(route('account.tickets.show', $ticket));
        $this->assertDatabaseHas('support_ticket_messages', ['ticket_id' => $ticket->id, 'is_internal' => false]);
        Storage::fake('local');
        $this->actingAs($customer)->post(route('account.tickets.documents.store', $ticket), [
            'title' => 'Order evidence', 'file' => UploadedFile::fake()->create('evidence.txt', 10, 'text/plain'),
        ])->assertRedirect();
        $this->assertDatabaseHas('documents', ['documentable_type' => 'support_ticket', 'documentable_id' => $ticket->id, 'visibility' => 'customer_shared']);
        $this->actingAs($customer)->get(route('account.tickets.show', $ticket))->assertOk()->assertSee('Please update me about this order.')->assertSee('Order evidence');
    }

    public function test_customer_cannot_view_another_customers_ticket(): void
    {
        $owner = User::query()->create(['name' => 'Ticket Owner', 'email' => 'ticket-owner@example.test', 'password' => 'password']);
        $other = User::query()->create(['name' => 'Other Customer', 'email' => 'ticket-other@example.test', 'password' => 'password']);
        $ticket = SupportTicket::query()->create(['ticket_number' => 'NX-TK-OWNED-001', 'user_id' => $owner->id, 'subject' => 'Private ticket', 'category' => 'general', 'priority' => 'normal', 'status' => 'open']);

        $this->actingAs($other)->get(route('account.tickets.show', $ticket))->assertNotFound();
    }

    public function test_internal_admin_notes_are_hidden_from_customer_conversation(): void
    {
        $customer = User::query()->create(['name' => 'Ticket Customer', 'email' => 'ticket-customer2@example.test', 'password' => 'password']);
        $admin = User::query()->create(['name' => 'Support Admin', 'email' => 'ticket-admin@example.test', 'password' => 'password']);
        $role = Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $admin->roles()->attach($role->id, ['assigned_at' => now()]);
        $ticket = SupportTicket::query()->create(['ticket_number' => 'NX-TK-OWNED-002', 'user_id' => $customer->id, 'subject' => 'Internal note test', 'category' => 'general', 'priority' => 'normal', 'status' => 'open']);

        $this->actingAs($admin)->post(route('admin.tickets.reply', $ticket), ['message' => 'Staff-only investigation note.', 'is_internal' => 1])->assertRedirect();
        $this->actingAs($customer)->get(route('account.tickets.show', $ticket))->assertOk()->assertDontSee('Staff-only investigation note.');
        $this->assertDatabaseHas('support_ticket_messages', ['ticket_id' => $ticket->id, 'body' => 'Staff-only investigation note.', 'is_internal' => true]);
    }
}
