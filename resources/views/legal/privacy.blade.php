@extends('legal.layout')

{{--
    Privacy notice (Data Privacy Act of 2012, RA 10173), in plain words. The "who sees it" table follows the
    need-to-know matrix of the Phase A security review (design/phaseA/CHANGES.md). Draft: a lawyer should review it.
--}}
@php
    $contact = config('privacy.contact_email');
    $yes = '<span class="legal-yes">Yes</span>';
@endphp

@section('title', 'Privacy notice · RSYNC')
@section('heading', 'Privacy notice')
@section('intro', 'Last updated ' . config('privacy.notice_date') . '. What we collect, why, who sees it, how long we keep it, and your rights.')

@section('toc')
<li><a href="#who">Who we are</a></li>
<li><a href="#what">What we collect and why</a></li>
<li><a href="#sees">Who sees what</a></li>
<li><a href="#helpers">Services that help us</a></li>
<li><a href="#keep">How long we keep it</a></li>
<li><a href="#rights">Your rights</a></li>
<li><a href="#safe">How we keep it safe</a></li>
<li><a href="#contact">Contact us</a></li>
@endsection

@section('body')
<section class="legal-short" aria-labelledby="short-h">
    <h2 id="short-h">In short</h2>
    <p>We collect what is needed to find a room, rent it out and keep records of a stay. Your landlord and you see your contract and payments; RSYNC admins do not. We never sell your data. You can download your data or ask us to delete your account from your Account page.</p>
</section>

<h2 id="who">1. Who we are</h2>
<ul>
    <li>RSYNC is run by the RSYNC project team in Baguio City. We decide how your personal data is used (the personal information controller).</li>
    <li>Our data protection contact: <a href="mailto:{{ $contact }}">{{ $contact }}</a>.</li>
</ul>

<h2 id="what">2. What we collect and why</h2>
<div class="legal-table-wrap">
<table class="legal-table">
    <caption class="sr">What we collect and why</caption>
    <thead><tr><th scope="col">What</th><th scope="col">Why</th></tr></thead>
    <tbody>
        <tr><td>Email and password (stored scrambled)</td><td>To make your account and let you log in.</td></tr>
        <tr><td>Name, birthday, phone number, social media link, profile photo</td><td>So a landlord knows who is applying, and so you can be reached about a room.</td></tr>
        <tr><td>Emergency contact (tenants)</td><td>So your landlord can call someone if something happens while you stay.</td></tr>
        <tr><td>Valid ID (tenants, optional)</td><td>So a landlord you applied to, or rent from, can check who you are.</td></tr>
        <tr><td>Permits and clearances (landlords)</td><td>So an RSYNC admin can check that the boarding house is legal before its rooms are shown.</td></tr>
        <tr><td>Applications, contracts, rent, payments, bills</td><td>To run the rental between you and your landlord and keep records of it.</td></tr>
        <tr><td>Repair requests and photos</td><td>So your landlord can fix things in your room.</td></tr>
        <tr><td>Messages, questions to landlords, reviews, reports</td><td>To let tenants and landlords talk, and to keep RSYNC safe.</td></tr>
        <tr><td>When you agreed to these terms, IP address when you accept a contract, login records</td><td>To prove what was agreed, and to stop break-ins and spam.</td></tr>
    </tbody>
</table>
</div>

<h2 id="sees">3. Who sees what</h2>
<p>Only the people who need it. RSYNC admins run the platform: they check landlords' permits, handle reports and suspend accounts that break the rules. They do <b>not</b> see your rent, payments, contract, ID or repairs.</p>
<div class="legal-table-wrap">
<table class="legal-table">
    <caption class="sr">Who sees each kind of data</caption>
    <thead><tr><th scope="col">Data</th><th scope="col">You</th><th scope="col">Your landlord</th><th scope="col">RSYNC admin</th><th scope="col">Public</th></tr></thead>
    <tbody>
        <tr><td>Room listing (name, price, address, photos)</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">{!! $yes !!}</td><td data-label="Public">Yes, once the landlord is approved</td></tr>
        <tr><td>Contract, rent, deposit, payments, bills</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">No</td><td data-label="Public">No</td></tr>
        <tr><td>Valid ID</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">Only while you apply or rent there</td><td data-label="RSYNC admin">No</td><td data-label="Public">No</td></tr>
        <tr><td>Phone, birthday, emergency contact</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">Phone and age while you apply or rent there; emergency contact while you rent</td><td data-label="RSYNC admin">No</td><td data-label="Public">No</td></tr>
        <tr><td>Repair requests and photos</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">No</td><td data-label="Public">No</td></tr>
        <tr><td>Messages</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">Only a message someone reported</td><td data-label="Public">No</td></tr>
        <tr><td>Landlord permits</td><td data-label="You">Landlord: yes</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">Yes, to approve them</td><td data-label="Public">No</td></tr>
        <tr><td>Name and email</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">Yes, to handle reports and suspensions</td><td data-label="Public">No</td></tr>
        <tr><td>Reviews</td><td data-label="You">{!! $yes !!}</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">{!! $yes !!}</td><td data-label="Public">Yes, unless hidden</td></tr>
        <tr><td>Landlord plan</td><td data-label="You">Landlord: yes</td><td data-label="Your landlord">{!! $yes !!}</td><td data-label="RSYNC admin">Plan and dates, not amounts paid</td><td data-label="Public">No</td></tr>
    </tbody>
</table>
</div>

<h2 id="helpers">4. Services that help us</h2>
<ul>
    <li><b>Supabase</b> stores the database and files (in Singapore). <b>Render</b> runs the website (in Singapore).</li>
    <li><b>Brevo</b> sends our emails (codes, notices).</li>
    <li>Maps and place search use <b>OpenStreetMap</b>, <b>Photon</b> and <b>Nominatim</b>: they get only the map area and the words you type in the search box.</li>
    <li>Fonts and icons come from <b>Google Fonts</b> and <b>unpkg</b>: they see your IP address, like any website you open.</li>
    <li>They work only on our instructions. We do not sell or rent your data to anyone.</li>
</ul>

<h2 id="keep">5. How long we keep it</h2>
<div class="legal-table-wrap">
<table class="legal-table">
    <caption class="sr">How long each kind of data is kept</caption>
    <thead><tr><th scope="col">Data</th><th scope="col">Kept</th></tr></thead>
    <tbody>
        <tr><td>Account details, photo, permits</td><td>While your account is open. Removed within 15 days after you ask to delete your account.</td></tr>
        <tr><td>Valid ID (tenants)</td><td>Deleted automatically 30 days after your last application or contract ends, and never while an application is open or a contract is running. Also removed when you delete your account.</td></tr>
        <tr><td>Contracts, payments, bills, repair requests, contract messages, move-in checklists</td><td>5 years after the contract ends, because the landlord and the tenant may need them for disputes and taxes. Then the daily clean-up removes the messages, the checklist and its photos, repair photos and the details of how the contract was accepted. Money records the landlord needs stay without them; a contract with no money records is deleted. After a deletion request they stay with your name replaced; repair photos are deleted.</td></tr>
        <tr><td>Applications that did not become a contract, and their messages</td><td>While your account is open. Removed when you delete your account.</td></tr>
        <tr><td>Questions sent to landlords from a room page</td><td>12 months.</td></tr>
        <tr><td>Notices in the bell (already read)</td><td>6 months.</td></tr>
        <tr><td>Password reset codes</td><td>Removed within a day.</td></tr>
        <tr><td>Admin activity log</td><td>5 years, to show who did what.</td></tr>
        <tr><td>Server logs</td><td>14 days.</td></tr>
    </tbody>
</table>
</div>

<h2 id="rights">6. Your rights</h2>
<p>Under the Data Privacy Act (Sections 16 to 18) you have the right to:</p>
<ul>
    <li><b>Be told</b> what we do with your data (this page).</li>
    <li><b>See and get a copy</b> of your data: Account, Your data, <b>Download my data</b> gives you one file.</li>
    <li><b>Correct</b> it: Account, Personal details.</li>
    <li><b>Object</b> to a use, or take back a consent you gave.</li>
    <li><b>Have it deleted or blocked</b>: Account, Your data, <b>Request account deletion</b>. We answer within 15 days.</li>
    <li><b>Be paid damages</b> if your data is misused, and <b>complain</b> to the National Privacy Commission (privacy.gov.ph).</li>
</ul>

<h2 id="safe">7. How we keep it safe</h2>
<ul>
    <li>IDs, permits and repair photos are in a private storage area and open only for the people in the table above.</li>
    <li>The website uses HTTPS. Passwords and reset codes are stored scrambled. Every admin action is logged.</li>
    <li>If a breach puts you at risk, we tell you and the National Privacy Commission within 72 hours.</li>
</ul>

<h2 id="contact">8. Contact us</h2>
<ul>
    <li>Questions or requests: <a href="mailto:{{ $contact }}">{{ $contact }}</a>.</li>
    <li>See also the <a href="{{ route('terms') }}">Terms and conditions</a>.</li>
</ul>
<p class="legal-note">Draft for a student project. To be reviewed by a lawyer before public launch.</p>
@endsection
