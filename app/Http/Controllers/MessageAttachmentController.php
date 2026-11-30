<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\Request;

class MessageAttachmentController extends Controller
{
    public function __invoke(Request $request, Message $message)
    {
        $user = $request->user();
        $conversation = $message->conversation;

        // Hanya pemilik percakapan atau admin yang boleh mengambil lampiran.
        // GANTI "$user->role === 'admin'" dengan cara proyek Anda mengecek admin.
        abort_unless(
            $conversation && ($conversation->user_id === $user->id || $user->role === 'admin'),
            403
        );

        [$meta, $data] = array_pad(explode(',', (string) $message->attachment, 2), 2, null);
        abort_if($data === null, 404);

        $bytes = str_contains($meta, ';base64') ? base64_decode($data) : rawurldecode($data);
        $name = $message->attachment_name ?: 'lampiran';
        $type = $message->attachment_type ?: 'application/octet-stream';

        // ?inline=1 -> ditampilkan (untuk gambar), selain itu -> di-download
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response()->streamDownload(
            fn() => print($bytes),
            $name,
            ['Content-Type' => $type],
            $disposition
        );
    }
}
