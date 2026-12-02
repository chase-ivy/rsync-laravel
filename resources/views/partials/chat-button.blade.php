{{--
    "Message" button that opens a conversation (resources/js/chat.js, partials/chat-dialog): an application ($chatApp = its id)
    or a running contract ($chatApp = 't' followed by the tenants.tenant_id, e.g. "t12").
    Pass every value (an @include also sees the parent's variables, so nothing is left to a default from there):
    $chatApp (application id), $chatName (the other person), $chatRoom (room name), $chatUnread (new messages, 0 = no badge),
    $chatLabel ("Message", "Message landlord"), $chatSr (words after the label for screen readers), $chatClass (button classes).
--}}
<button type="button" class="{{ $chatClass }} chat-open" data-chat="{{ $chatApp }}" data-chat-name="{{ $chatName }}" data-chat-room="{{ $chatRoom }}">
    <i class="bx bx-message-rounded-dots" aria-hidden="true"></i>{{ $chatLabel }}<span class="chat-sr"> {{ $chatSr }}</span>
    @if ($chatUnread > 0)
        <span class="chat-badge" data-chat-badge>{{ $chatUnread }} new<span class="chat-sr"> {{ $chatUnread === 1 ? 'message' : 'messages' }}</span></span>
    @endif
</button>
