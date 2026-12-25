@once
    <style>
        .announcement-card {
            background: #242528;
            color: #fafafa;
            border-radius: 14px;
            padding: 18px;
            font-family: system-ui, sans-serif;
            overflow-wrap: anywhere;
            text-align: left;
        }
        .announcement-card .announcement-gym {
            color: #c2c5cd;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: .065em;
            line-height: 1.5;
            text-transform: uppercase;
        }
        .announcement-card .announcement-title {
            display: block;
            margin: 9px 0 0;
            font-size: 17px;
            line-height: 1.35;
            font-weight: 700;
            white-space: pre-wrap;
        }
        .announcement-card .announcement-message {
            margin: 7px 0 0;
            color: #e5e7eb;
            font-size: 14px;
            font-weight: 400;
            line-height: 1.55;
            white-space: pre-wrap;
        }
        .announcement-card img {
            display: block;
            width: 100%;
            height: auto;
            margin-top: 14px;
            border-radius: 9px;
        }
    </style>
@endonce
<div class="announcement-card">
    <div class="announcement-gym">{{ $gymName }}</div>
    <strong class="announcement-title" @if($live) x-text="title.trim() || 'Announcement title'" @endif>{{ $announcement->title ?? '' }}</strong>
    <p class="announcement-message" @if($live) x-text="body.trim() || 'Your message will appear here.'" @endif>{{ $announcement->body ?? '' }}</p>
    @if($live)
        <template x-if="image"><img :src="image" alt="Announcement attachment"></template>
    @elseif($attachment)
        <img src="{{ asset('storage/'.$attachment) }}" alt="Announcement attachment" loading="lazy">
    @endif
</div>
