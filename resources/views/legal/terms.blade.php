@extends('legal.layout')

{{-- Text from design/research/terms.md, in plain words (adviser option 4). Draft: a lawyer should review it. --}}
@php
    $contact = config('privacy.contact_email');
@endphp

@section('title', 'Terms and conditions · RSYNC')
@section('heading', 'Terms and conditions')
@section('intro', 'Last updated ' . config('privacy.notice_date') . '. About a 5-minute read.')

@section('toc')
<li><a href="#what">What RSYNC is</a></li>
<li><a href="#account">Your account</a></li>
<li><a href="#listings">Listings</a></li>
<li><a href="#payments">Payments you record</a></li>
<li><a href="#reviews">Reviews and reports</a></li>
<li><a href="#notallowed">Not allowed</a></li>
<li><a href="#privacy">Your privacy</a></li>
<li><a href="#plans">Landlord plans</a></li>
<li><a href="#liability">What we are responsible for</a></li>
<li><a href="#changes">Changes and contact</a></li>
<li><a href="#law">Which law applies</a></li>
@endsection

@section('body')
<section class="legal-short" aria-labelledby="short-h">
    <h2 id="short-h">In short</h2>
    <p>RSYNC connects tenants and landlords. It is not part of your rental contract and does not hold rent money. Be honest, be respectful, never pay before seeing the room, and report anything that looks wrong.</p>
</section>

<h2 id="what">1. What RSYNC is</h2>
<ul>
    <li>RSYNC helps you find rooms and bed spaces in Baguio City, and helps landlords list and manage them.</li>
    <li><b>RSYNC is not a landlord, agent or broker, and is not part of any rental contract.</b> The contract is between the landlord and the tenant only.</li>
    <li>Contract templates in RSYNC are there to help. They are not legal advice.</li>
</ul>

<h2 id="account">2. Your account</h2>
<ul>
    <li>Give true, current details. You must be 18 or older; if you are younger, a parent or guardian must agree.</li>
    <li>Keep your password to yourself. You are responsible for what is done with your account.</li>
    <li>Landlords send their permits (business permit, fire safety certificate, sanitary permit). Their rooms are shown only after an RSYNC admin approves them. If you rent out rooms you do not own, you need the owner's written consent.</li>
    <li>We may suspend an account that breaks these terms. We tell you why, unless the law or someone's safety does not allow it. The rooms of a suspended landlord are hidden.</li>
</ul>

<h2 id="listings">3. Listings</h2>
<ul>
    <li>Show the real room, price, photos, fees, utilities and house rules.</li>
    <li>Follow the law, including the Rent Control Act (RA 9653) where it applies: for rent of ₱{{ number_format((float) config('rent_control.max_rent')) }} a month or less, at most {{ config('rent_control.max_advance_months') }} month of advance rent and {{ config('rent_control.max_deposit_months') }} months of deposit. RSYNC refuses contract terms above these limits.</li>
    <li>Do not turn people away because of religion, ethnicity, disability or similar reasons.</li>
    <li>We may hide or remove a listing that breaks these terms.</li>
</ul>

<h2 id="payments">4. Payments you record</h2>
<ul>
    <li>Tenants and landlords can <b>record</b> payments in RSYNC. <b>Your landlord confirms them.</b> RSYNC admins do not see or confirm your payments.</li>
    <li>Unless a page clearly says so, <b>RSYNC does not hold or send rent money.</b> The records help both sides keep track; they do not replace official receipts.</li>
    <li><b>Never pay before you have seen the room</b> and checked the landlord. Report anyone who asks you to.</li>
</ul>

<h2 id="reviews">5. Reviews and reports</h2>
<ul>
    <li>Only tenants with a real stay in RSYNC can review a place.</li>
    <li>Reviews must be honest, about your own stay, and free of insults and private details.</li>
    <li>We do not remove a review just because it is negative. We hide reviews that break these rules.</li>
    <li>Anyone can report a listing, a landlord or a message. We look at each report and record our decision.</li>
</ul>

<h2 id="notallowed">6. Not allowed</h2>
<ul>
    <li>False or copied listings and photos, or scams.</li>
    <li>Harassing, threatening or discriminating against others.</li>
    <li>Illegal, sexual or violent content, or other people's personal details.</li>
    <li>Spam, scraping, or trying to break into RSYNC.</li>
    <li>Pushing anyone out unlawfully: locking them out, cutting water or power, or taking their things. A landlord may end a contract early only with the tenant's agreement or for a reason the law allows.</li>
</ul>

<h2 id="privacy">7. Your privacy</h2>
<ul>
    <li>We follow the Data Privacy Act of 2012 (RA 10173) and collect only what RSYNC needs: account details, listings, messages, documents and payment records.</li>
    <li>A tenant's and a landlord's details are shared with each other only for an inquiry, an application or a stay.</li>
    <li>We do not sell your data.</li>
    <li>You can download your data or ask us to delete your account from your Account page, or write to <a href="mailto:{{ $contact }}">{{ $contact }}</a>. You may also complain to the National Privacy Commission. See the <a href="{{ route('privacy') }}">Privacy notice</a>.</li>
</ul>

<h2 id="plans">8. Landlord plans</h2>
<ul>
    <li>RSYNC has a free plan and paid plans. What each includes is on the <a href="{{ route('home') }}#plans">Plans</a> part of the home page.</li>
    <li>Paid plans are paid monthly in advance and renew until you cancel.</li>
    <li><b>Upgrade:</b> starts right away.</li>
    <li><b>Downgrade:</b> starts at the end of the period you paid for.</li>
    <li><b>Cancel:</b> any time. Paid features keep working until the end of the paid period. Started periods are not refunded, unless the law requires it or we made a billing mistake.</li>
    <li>We tell you at least 30 days before a price change.</li>
</ul>

<h2 id="liability">9. What we are responsible for</h2>
<ul>
    <li>We work to keep RSYNC correct and running, but we cannot promise that every listing, person or room is as described, or that RSYNC never goes down.</li>
    <li>RSYNC is not responsible for disagreements, damage or losses between landlords and tenants, such as unpaid rent, deposits or the state of a room.</li>
    <li>Where the law allows, the most we owe you is what you paid RSYNC in the last 12 months, or ₱1,000 if you paid nothing. This does not cover fraud or gross negligence.</li>
</ul>

<h2 id="changes">10. Changes and contact</h2>
<ul>
    <li>We may update these terms. We post the new version and tell you about important changes before they apply.</li>
    <li>Questions: <a href="mailto:{{ $contact }}">{{ $contact }}</a>.</li>
</ul>

<h2 id="law">11. Which law applies</h2>
<ul>
    <li>Philippine law. Problems are first talked through in good faith, then taken to the proper courts of Baguio City, unless the law says otherwise.</li>
</ul>
<p class="legal-note">Draft for a student project. To be reviewed by a lawyer before public launch.</p>
@endsection
