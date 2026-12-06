@php
    $isOwner = auth()->check() && auth()->id() === $viewingRequest->user_id;
    $awaiting = $viewingRequest->isAwaitingRequesterInfo();
    $replied = filled($viewingRequest->supplement_note);
    $hasAsk = filled($viewingRequest->technical_note) && ($awaiting || $replied);
    $hint = $viewingRequest->infoExchangeHint();
    if ($isOwner) {
        if ($awaiting) {
            $hint = 'เจ้าหน้าที่ขอข้อมูลเพิ่ม กรุณาส่งข้อความด้านล่าง';
        } elseif ($replied) {
            $hint = 'ท่านส่งข้อมูลเพิ่มแล้ว — สามารถตรวจข้อความที่ส่งไปได้ด้านล่างนี้';
        }
    }
@endphp
@if ($awaiting || $replied || $hasAsk)
    <section class="detail-block {{ $awaiting ? 'tone-sand' : 'tone-blue' }}" aria-label="การขอข้อมูลเพิ่ม">
        <div class="detail-block-head">
            <span class="detail-block-icon"><x-icon name="message" /></span>
            <div>
                <h2>การขอข้อมูลเพิ่ม</h2>
                <p>
                    @if ($hint)
                        {{ $hint }}
                    @else
                        ข้อความระหว่างเจ้าหน้าที่กับผู้ยื่นคำขอ
                    @endif
                </p>
            </div>
            @if ($awaiting)
                <span class="pill pill-warning">{{ $isOwner ? 'รอท่านส่งข้อมูล' : 'รอข้อมูลจากผู้ยื่น' }}</span>
            @elseif ($viewingRequest->requesterHasRepliedInfo() || $replied)
                <span class="pill pill-success">{{ $isOwner ? 'ท่านส่งข้อมูลแล้ว' : 'ผู้ยื่นส่งกลับแล้ว' }}</span>
            @endif
        </div>

        <div class="detail-facts" style="grid-template-columns:1fr">
            @if ($hasAsk)
                <div class="span-2">
                    <span>{{ $isOwner ? 'ข้อความที่เจ้าหน้าที่ขอจากท่าน' : 'ข้อความจากเจ้าหน้าที่ถึงผู้ยื่น' }}</span>
                    <strong class="detail-prose">{{ $viewingRequest->technical_note }}</strong>
                    @if ($viewingRequest->officerReviewer)
                        <small style="display:block;margin-top:0.35rem;color:var(--muted)">
                            ผู้ขอข้อมูล: {{ $viewingRequest->officerReviewer->name }}
                            · {{ $viewingRequest->officerReviewer->email }}
                        </small>
                    @endif
                </div>
            @endif

            @if ($replied)
                <div class="span-2">
                    <span>{{ $isOwner ? 'ข้อความที่ท่านส่งถึงเจ้าหน้าที่แล้ว' : 'ข้อความตอบกลับจากผู้ยื่นถึงเจ้าหน้าที่' }}</span>
                    <strong class="detail-prose">{{ $viewingRequest->supplement_note }}</strong>
                    @unless ($isOwner)
                        @if ($viewingRequest->user)
                            <small style="display:block;margin-top:0.35rem;color:var(--muted)">
                                จาก: {{ $viewingRequest->user->name }}
                                · {{ $viewingRequest->user->email }}
                            </small>
                        @endif
                    @else
                        <small style="display:block;margin-top:0.35rem;color:var(--muted)">
                            บันทึกในระบบแล้ว เจ้าหน้าที่สามารถอ่านข้อความนี้ได้
                        </small>
                    @endunless
                </div>
            @elseif ($awaiting)
                <div class="span-2">
                    <span>สถานะการตอบกลับ</span>
                    <strong>{{ $isOwner ? 'ท่านยังไม่ได้ส่งข้อมูลเพิ่ม' : 'ยังไม่ได้รับข้อมูลเพิ่มจากผู้ยื่นคำขอ' }}</strong>
                </div>
            @endif
        </div>
    </section>
@endif
