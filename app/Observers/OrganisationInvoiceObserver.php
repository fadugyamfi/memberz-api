<?php

namespace App\Observers;

use App\Mail\OrganisationInvoiceCreated;
use App\Mail\OrganisationInvoiceUpdated;
use App\Models\OrganisationInvoice;
use Illuminate\Support\Facades\Mail;
use Spatie\SlackAlerts\Facades\SlackAlert;

class OrganisationInvoiceObserver
{

    private $supportEmail = 'support@memberz.org';
    private $noReplyEmail = 'no-reply@memberz.org';

    /**
     * Handle the organisation invoice "created" event.
     *
     * @param  OrganisationInvoice  $organisationInvoice
     * @return void
     */
    public function created(OrganisationInvoice $organisationInvoice)
    {
        $organisationInvoice->generateInvoiceNumber();

        $this->sendEmailNotification($organisationInvoice, OrganisationInvoiceCreated::class);
    }

    /**
     * Handle the organisation invoice "updated" event.
     *
     * @param  OrganisationInvoice  $organisationInvoice
     * @return void
     */
    public function updated(OrganisationInvoice $organisationInvoice) {
        if( $organisationInvoice->getOriginal('paid') == 0 && $organisationInvoice->paid == 1 ) {

            $this->sendEmailNotification($organisationInvoice, OrganisationInvoiceUpdated::class);

            $organisationInvoice->smsAccountTopup?->credit();

            SlackAlert::message("Organisation Invoice Paid - Invoice ID: {$organisationInvoice->id}, Transaction Type: {$organisationInvoice->transactionType?->name}");
        }
    }

    /**
     * Send email notification for the organisation invoice.
     *
     * @param  OrganisationInvoice  $organisationInvoice
     * @param  string  $type
     * @return void
     */
    private function sendEmailNotification(OrganisationInvoice $organisationInvoice, string $type) {
        foreach([$this->supportEmail, $organisationInvoice->memberAccount?->username ] as $email) {
            $mail = Mail::to($email);

            switch($email) {
                case $this->supportEmail:
                    $mail->queue( new $type($organisationInvoice, $this->noReplyEmail) );
                    break;
                default:
                    $mail->queue( new $type($organisationInvoice) );
                    break;
            }
        }
    }
}
