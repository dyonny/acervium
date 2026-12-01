<?php

namespace App\Mail;

use App\Models\PedidoProposta;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso à equipe comercial: chegou um pedido de proposta pelo site. Responder vai direto para quem pediu. */
class NovoPedidoProposta extends Mailable
{
    public function __construct(public PedidoProposta $pedido)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pedido de proposta Acervium: '.$this->pedido->orgao.($this->pedido->uf ? ' ('.$this->pedido->uf.')' : ''),
            replyTo: [new Address($this->pedido->email, $this->pedido->nome)],
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.pedido-proposta');
    }
}
