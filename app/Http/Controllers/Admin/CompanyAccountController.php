<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Activity;
use App\Support\CompanyLedger;
use Illuminate\Http\Request;

class CompanyAccountController extends Controller
{
    public function index()
    {
        $rows = Company::query()->orderBy('name')->get()->map(function ($c) {
            $c->charged = CompanyLedger::charged($c);
            $c->settled = CompanyLedger::settled($c);
            $c->owing = CompanyLedger::outstanding($c);

            return $c;
        });

        return view('admin.billing.companies', compact('rows'));
    }

    public function show(Company $company)
    {
        return view('admin.billing.company', [
            'c' => $company,
            'entries' => Payment::query()->with('reservation.guest')->where('company_id', $company->id)->whereIn('type', ['credit', 'settlement'])->orderByDesc('paid_at')->get(),
            'owing' => CompanyLedger::outstanding($company), 'available' => CompanyLedger::available($company),
            'invoices' => Invoice::query()->where('company_id', $company->id)->where('status', 'issued')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    /** The company pays the hotel (bank transfer, cheque...). Reduces what they owe; does not touch any guest's balance. */
    public function settle(Request $r, Company $company)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0.01', 'method' => 'required|in:bank,upi,cheque,cash,other', 'reference' => 'nullable|string|max:80']);
        if ($d['amount'] > CompanyLedger::outstanding($company) + 0.009) {
            return back()->with('err', 'That is more than the company owes ('.\App\Support\Money::inr(CompanyLedger::outstanding($company)).').');
        }
        $p = Payment::create($d + ['company_id' => $company->id, 'type' => 'settlement', 'status' => 'paid', 'paid_at' => now(), 'user_id' => auth()->id(),
            'cash_shift_id' => $d['method'] === 'cash' ? \App\Support\CashDesk::currentShiftId() : null]);
        Activity::log('company.settled', $p, $company->name.' paid '.\App\Support\Money::inr($d['amount']));

        return back()->with('ok', 'Payment recorded against '.$company->name.'.');
    }
}
