<?php
namespace App\Events;

use App\Models\FileUpload;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FileUploadStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public FileUpload $upload)
    {
    }

    public function broadcastOn(): Channel
    {
        return new Channel('uploads');
    }

    public function broadcastAs(): string
    {
        return 'status.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'upload_id' => $this->upload->id,
            'status' => $this->upload->status,
            'processed_at' => $this->upload->processed_at,
            'created_at' => $this->upload->created_at,
        ];
    }
}
