<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReplyChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContactMessageReplyRequest;
use App\Models\ContactMessage;
use App\Services\ContactMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactMessageController extends Controller
{
    public function __construct(private ContactMessageService $messages) {}

    public function index(Request $request): View
    {
        $query = ContactMessage::withCount('replies')->latest();

        if ($request->boolean('unread')) {
            $query->unread();
        } elseif ($request->boolean('read')) {
            $query->read();
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('phone', 'like', '%'.$search.'%')
                    ->orWhere('message', 'like', '%'.$search.'%');
            });
        }

        $stats = [
            'total' => ContactMessage::count(),
            'unread' => ContactMessage::unread()->count(),
            'read' => ContactMessage::read()->count(),
        ];

        $messages = $query->paginate(15)->withQueryString();

        return view('admin.messages.index', compact('messages', 'stats'));
    }

    public function show(ContactMessage $message): View
    {
        $message->markAsRead();
        $message->load(['replies.user', 'user']);

        $adjacent = [
            'newer' => ContactMessage::where('created_at', '>', $message->created_at)->oldest()->first(),
            'older' => ContactMessage::where('created_at', '<', $message->created_at)->latest()->first(),
        ];

        return view('admin.messages.show', compact('message', 'adjacent'));
    }

    public function reply(ContactMessageReplyRequest $request, ContactMessage $message): RedirectResponse
    {
        $channel = ReplyChannel::from($request->validated('channel'));

        $reply = $this->messages->adminReply(
            $message,
            auth()->user(),
            $request->validated('body') ?? '',
            $channel,
        );

        if ($request->hasFile('attachment')) {
            $reply->update([
                'attachment' => upload_message_attachment($request->file('attachment')),
            ]);
        }

        $flash = match ($channel) {
            ReplyChannel::Panel => 'پاسخ در پنل کاربری مشتری ثبت شد.',
            ReplyChannel::PanelSms => $reply->sms_sent
                ? 'پاسخ در پنل ثبت شد و پیامک اطلاع‌رسانی ارسال شد.'
                : 'پاسخ در پنل ثبت شد. (شماره موبایل ثبت نشده — پیامک ارسال نشد)',
            ReplyChannel::Sms => $reply->sms_sent
                ? 'پاسخ با پیامک ارسال شد و در پنل نیز ثبت گردید.'
                : 'پاسخ در پنل ثبت شد. (شماره موبایل ثبت نشده — پیامک ارسال نشد)',
            ReplyChannel::Email => $reply->email_sent
                ? 'پاسخ با ایمیل ارسال شد و در پنل نیز ثبت گردید.'
                : 'پاسخ در پنل ثبت شد. (ارسال ایمیل ناموفق بود)',
        };

        return redirect()
            ->route('admin.messages.show', $message)
            ->with('success', $flash);
    }

    public function poll(Request $request, ContactMessage $message): JsonResponse
    {
        $message->markAsRead();

        $afterId = (int) $request->query('after_id', 0);
        $isImage = fn ($p) => in_array(strtolower(pathinfo((string) $p, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);

        $replies = $message->replies()
            ->where('id', '>', $afterId)
            ->where('is_from_admin', false)
            ->oldest('id')
            ->get();

        return response()->json([
            'closed' => (bool) $message->is_closed,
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

    public function markUnread(ContactMessage $message): RedirectResponse
    {
        $message->markAsUnread();

        return back()->with('success', 'پیام به‌عنوان خوانده‌نشده علامت‌گذاری شد.');
    }

    public function markAllRead(): RedirectResponse
    {
        ContactMessage::unread()->update(['is_read' => true]);

        return redirect()
            ->route('admin.messages.index')
            ->with('success', 'همه پیام‌ها خوانده شدند.');
    }

    public function close(ContactMessage $message): RedirectResponse
    {
        $message->update([
            'is_closed' => true,
            'closed_at' => now(),
            'closed_by' => auth()->id(),
        ]);

        return back()->with('success', 'گفتگو بسته شد.');
    }

    public function reopen(ContactMessage $message): RedirectResponse
    {
        $message->update([
            'is_closed' => false,
            'closed_at' => null,
            'closed_by' => null,
        ]);

        return back()->with('success', 'گفتگو باز شد.');
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();

        return redirect()->route('admin.messages.index')->with('success', 'پیام حذف شد.');
    }
}