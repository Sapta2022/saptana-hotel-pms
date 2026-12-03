<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Services\PdfDocuments;

/** PDF downloads for documents that already have a screen: guest invoices and purchase orders. */
class PdfController extends Controller
{
    private function send(string $pdf, string $name)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"']);
    }

    public function invoice(Invoice $invoice)
    {
        return $this->send(PdfDocuments::invoice($invoice), str_replace('/', '-', $invoice->number));
    }

    /** The guest's signed link, so the PDF can be opened without signing in. */
    public function publicInvoice(Invoice $invoice)
    {
        return $this->send(PdfDocuments::invoice($invoice), str_replace('/', '-', $invoice->number));
    }

    public function purchaseOrder(PurchaseOrder $order)
    {
        return $this->send(PdfDocuments::purchaseOrder($order), $order->number);
    }
}
