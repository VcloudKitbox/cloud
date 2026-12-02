<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through Brevo's transactional email API (https://developers.brevo.com/reference/sendtransacemail).
 * .env: MAIL_MAILER=brevo, BREVO_API_KEY=xkeysib-..., MAIL_FROM_ADDRESS (a sender verified in Brevo).
 */
class BrevoTransport extends AbstractTransport
{
    public function __construct(private string $key, private string $endpoint = 'https://api.brevo.com/v3/smtp/email')
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();
        $addr = fn (Address $a) => array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]);

        // Brevo needs "to" as the visible recipients; envelope recipients not in To/Cc are sent as Bcc
        $to = array_map($addr, $email->getTo());
        $cc = array_map($addr, $email->getCc());
        $listed = array_map(fn ($a) => strtolower($a['email']), array_merge($to, $cc));
        $bcc = array_values(array_filter(array_map($addr, array_merge($email->getBcc(), $envelope->getRecipients())),
            fn ($a) => !in_array(strtolower($a['email']), $listed, true)));
        $bcc = array_values(array_intersect_key($bcc, array_unique(array_map(fn ($a) => strtolower($a['email']), $bcc))));

        $payload = array_filter([
            'sender' => $addr($email->getFrom()[0] ?? $envelope->getSender()),
            'to' => $to,
            'cc' => $cc ?: null,
            'bcc' => $bcc ?: null,
            'replyTo' => $email->getReplyTo() ? $addr($email->getReplyTo()[0]) : null,
            'subject' => $email->getSubject(),
            'htmlContent' => $email->getHtmlBody() ?: null,
            'textContent' => $email->getTextBody() ?: null,
            'attachment' => array_map(fn ($p) => ['name' => $p->getFilename() ?: 'attachment', 'content' => base64_encode($p->getBody())], $email->getAttachments()) ?: null,
        ]);

        $res = Http::withHeaders(['api-key' => $this->key, 'accept' => 'application/json'])->timeout(30)->post($this->endpoint, $payload);
        if (!$res->successful()) {
            throw new TransportException('Brevo rejected the email (HTTP ' . $res->status() . '): ' . ($res->json('message') ?? $res->body()));
        }
        if ($id = $res->json('messageId')) $message->setMessageId(trim($id, '<>'));
    }

    public function __toString(): string { return 'brevo+api://api.brevo.com'; }
}
