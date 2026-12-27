<?php

namespace App\Mail;

/** The common email layout with one file attached (statements, scheduled reports). */
class CommonEmailWithAttachment extends CommonEmailTemplate
{
    public function __construct(object $template, int $companyId, private string $attachmentName, private string $attachmentBytes,
        private string $attachmentMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
    {
        parent::__construct($template, $companyId);
    }

    public function build()
    {
        return parent::build()->attachData($this->attachmentBytes, $this->attachmentName, ['mime' => $this->attachmentMime]);
    }
}
