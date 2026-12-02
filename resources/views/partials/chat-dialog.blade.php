{{--
    The conversation window (resources/js/chat.js fills it; every message goes in with textContent): about one
    application, or about one running contract ("t12"). An application conversation becomes read-only ("Earlier
    messages") once a contract was made from it; the contract conversation links back to it.
    $side = 'landlord' or 'tenant' (the person looking). Laptops: a window in the middle. Phones: the whole screen.
--}}
<dialog class="chat" id="chatDialog" aria-labelledby="chat-title" aria-describedby="chat-sub"
        data-url="{{ url('/messages') }}" data-side="{{ $side }}">
    <div class="chat-h">
        <button type="button" class="chat-btn chat-btn-line chat-back" data-chat-close>
            <i class="bx bx-chevron-left" aria-hidden="true"></i>Back<span class="chat-sr"> (close messages)</span>
        </button>
        <div class="chat-who">
            <h2><span id="chat-title">Messages</span> <span class="chat-tag" id="chat_tag" hidden>Read only</span></h2>
            <p id="chat-sub"></p>
        </div>
        <button type="button" class="chat-btn chat-btn-line chat-x" data-chat-close>
            <i class="bx bx-x" aria-hidden="true"></i>Close
        </button>
    </div>

    {{-- Contract conversation: the earlier messages from the application (only when there are some). --}}
    <button type="button" class="chat-arch" id="chat_arch" hidden>
        <i class="bx bx-history" aria-hidden="true"></i><span>Earlier messages from the application</span><i class="bx bx-chevron-right" aria-hidden="true"></i>
    </button>

    {{-- Safety tip for strangers arranging a room (application conversations only). --}}
    <p class="chat-safety" id="chat_safety"><i class="bx bx-shield-quarter" aria-hidden="true"></i>
        @if ($side === 'tenant')Don't send money or a deposit before you have seen the room and signed the contract in RSYNC.@else Never ask for money before the tenant has seen the room and the contract is signed in RSYNC.@endif
    </p>
    <div class="chat-log" id="chat_log" tabindex="-1">
        <p class="chat-sys" id="chat_intro" hidden></p>
        <p class="chat-empty" id="chat_empty">Loading messages…</p>
        <ol class="chat-list" id="chat_list" aria-label="Messages"></ol>
    </div>
    {{-- New messages from the other person are read out here (not the whole list). --}}
    <div class="chat-sr" id="chat_live" aria-live="polite"></div>
    <p class="chat-status" id="chat_status" role="status" hidden></p>

    <div class="chat-closed" id="chat_closed" hidden>
        <i class="bx bx-lock-alt" aria-hidden="true"></i><span></span>
        <button type="button" class="chat-btn chat-btn-dark" id="chat_current" hidden>Current messages</button>
    </div>

    <form class="chat-form" id="chat_form" novalidate hidden>
        <p class="chat-err" role="alert" id="chat_err" hidden></p>
        <label for="chat_body" class="chat-sr">Write a message</label>
        <div class="chat-row">
            <textarea id="chat_body" name="body" rows="1" maxlength="{{ \App\Models\ApplicationMessage::MAX }}" placeholder="Write a message" aria-describedby="chat_tip chat_count" autocomplete="off"></textarea>
            <button type="submit" class="chat-btn chat-btn-dark" id="chat_send">Send</button>
        </div>
        <div class="chat-foot">
            <span class="chat-tip" id="chat_tip">Enter sends. Shift and Enter starts a new line.</span>
            <span class="chat-count" id="chat_count" hidden></span>
        </div>
    </form>
</dialog>

{{-- Report a message you received. Cancel has the focus. --}}
<dialog class="chat-rep" id="chatReportDialog" role="alertdialog" aria-labelledby="chat-rep-title" aria-describedby="chat-rep-body">
    <form id="chat_rep_form" novalidate>
        <h2 id="chat-rep-title">Report this message?</h2>
        <p id="chat-rep-body">The RSYNC admin will read this message. The sender is not told about the report.</p>
        <blockquote class="chat-rep-quote" id="chat_rep_quote"></blockquote>
        <label for="chat_rep_reason">Reason <span class="chat-opt">(optional)</span></label>
        <textarea id="chat_rep_reason" rows="3" maxlength="{{ \App\Models\MessageReport::REASON_MAX }}" placeholder="For example: rude words, asks for money first, spam"></textarea>
        <p class="chat-err" role="alert" id="chat_rep_err" hidden></p>
        <div class="chat-rep-f">
            <button type="button" class="chat-btn chat-btn-line" data-rep-cancel autofocus>Cancel</button>
            <button type="submit" class="chat-btn chat-btn-danger" id="chat_rep_go">Report message</button>
        </div>
    </form>
</dialog>
