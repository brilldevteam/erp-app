<?php

namespace Workdo\HrAdvanced\Mail;

use Illuminate\Mail\Mailable;

/** One bilingual (English + Arabic) alert e-mail. $content is built by Services\Notifications\EmailDelivery and holds no sensitive values. */
class HrAlertMail extends Mailable
{
    public function __construct(public string $mailSubject, public array $content)
    {
    }

    public function build(): self
    {
        return $this->subject($this->mailSubject)->view('hr-advanced::mail.alert', ['c' => $this->content]);
    }
}
