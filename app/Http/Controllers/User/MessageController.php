<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ContactMessageReplyRequest;
use App\Http\Requests\User\StoreContactMessageRequest;
use App\Models\ContactMessage;
use App\Models\ContactMessageReply;
use App\Services\ContactMessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function __construct(private ContactMessageService $messages) {}

    public function index(): View
    {
        $messages = $this->messages->queryForUser(auth()->user())
            ->withCount('replies')
            ->latest()
            ->paginate(10);

        return view('user.messages.index', compact('messages'));
    }

    public function create(): View
    {
        return view('user.messages.create');
    }

    public function store(StoreContactMessageRequest $request)
    {
        $user = auth()->user();
    
        $data = [
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'subject' => $request->validated('subject'),
            'message' => $request->validated('message'),
        ];
    
        if ($request->hasFile('attachment')) {
            $data['attachment'] = upload_message_attachment($request->file('attachment'));
        }
    
        $message = ContactMessage::create($data);
    
        return redirect()
            ->route('user.messages.show', $message)
            ->with('success', 'پیام شما ثبت شد. به زودی پاسخ می‌دهیم.');
    }

    public function show(ContactMessage $message): View
    {
        $this->authorizeMessage($message);

        $this->messages->linkToUser($message, auth()->user());
        $this->messages->markRepliesReadForUser($message);

        $message->load(['replies.user']);

        return view('user.messages.show', compact('message'));
    }

    public function reply(ContactMessageReplyRequest $request, ContactMessage $message): RedirectResponse
    {
        $this->authorizeMessage($message);

        // گارد تیکت: گفتگوی بسته‌شده قابل پاسخ نیست (حتی با POST دستی)
        if ($message->isClosed()) {
            return back()->with('error', 'این گفتگو بسته شده است. برای موضوع جدید، پیام تازه ارسال کنید.');
        }
    
        $data = [
            'contact_message_id' => $message->id,
            'user_id' => auth()->id(),
            'body' => $request->validated('body'),
            'is_from_admin' => false,
            'reply_to' => $request->validated('reply_to') ?: null,
        ];
    
        if ($request->hasFile('attachment')) {
            $data['attachment'] = upload_message_attachment($request->file('attachment'));
        }
    
        ContactMessageReply::create($data);

        // به ادمین نشون بده که پاسخ جدید داره
        $message->markAsUnread();
        $message->update(['has_unread_reply_for_user' => false]);
    
        return redirect()
            ->route('user.messages.show', $message)
            ->with('success', 'پیام شما ارسال شد. به زودی پاسخ می‌دهیم.');
    }

    private function authorizeMessage(ContactMessage $message): void
    {
        if (! $this->messages->userCanAccess($message, auth()->user())) {
            abort(403);
        }
    }
        public function poll(Request $request, ContactMessage $message): JsonResponse
    {
        $this->authorizeMessage($message);

        $afterId = (int) $request->query('after_id', 0);
        $isImage = fn ($p) => in_array(strtolower(pathinfo((string) $p, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);

        $replies = $message->replies()
            ->where('id', '>', $afterId)
            ->where('is_from_admin', true)
            ->oldest('id')
            ->get();

        return response()->json([
            'closed' => $message->isClosed(),
            'messages' => $replies->map(fn ($r) => [
                'id'              => $r->id,
                'body'            => $r->body,
                'time'            => format_jalali($r->created_at, 'H:i'),
                'date'            => $r->created_at->toDateString(),
                'day_label'       => $r->created_at->isToday() ? 'امروز' : ($r->created_at->isYesterday() ? 'دیروز' : format_jalali($r->created_at, 'Y/m/d')),
                'attachment_url'  => $r->attachment ? asset('storage/' . $r->attachment) : null,
                'attachment_name' => $r->attachment ? basename($r->attachment) : null,
                'is_image'        => $r->attachment && $isImage($r->attachment),
                'reply_to'        => $r->reply_to,
            ])->values(),
        ]);
    }
}