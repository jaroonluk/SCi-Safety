@php
    $escalateLabel = $allowEscalate ?? false;
    $rejectHint = $escalateLabel
        ? 'อนุมัติหรือส่งรองคณบดีฝ่ายบริหารได้โดยไม่บังคับกรอกเหตุผล หากไม่อนุมัติต้องระบุเหตุผล'
        : 'อนุมัติได้โดยไม่บังคับกรอกเหตุผล หากไม่อนุมัติต้องระบุเหตุผล';
@endphp
<form method="POST" action="{{ route('requests.decide', $viewingRequest) }}" class="decision-dock action-panel tone-review">
    @csrf
    <input type="hidden" name="decision" value="">
    <div class="action-panel-head">
        <span class="action-panel-icon"><x-icon name="scale" /></span>
        <div>
            <h2>พิจารณาคำขอ</h2>
            <p>{{ $rejectHint }}</p>
        </div>
    </div>
    <div class="decision-bar">
        <button class="btn btn-success" type="button" data-decision="approve"><x-icon name="check" /> อนุมัติ</button>
        @if ($escalateLabel)
            <button class="btn btn-info" type="button" data-decision="escalate"><x-icon name="arrow" /> ส่งรองคณบดีฝ่ายบริหาร</button>
        @endif
        <button class="btn btn-danger" type="button" data-decision="reject"><x-icon name="alert" /> ไม่อนุมัติ</button>
    </div>
    <div class="sheet" hidden>
        <label class="field">
            <span data-comment-label>เหตุผล / ข้อความถึงผู้เกี่ยวข้อง (ถ้ามี)</span>
            <textarea name="comment" placeholder="ไม่บังคับกรอก ยกเว้นกรณีไม่อนุมัติ"></textarea>
        </label>
        <button class="btn btn-solid" type="submit"><x-icon name="check" /> ยืนยันคำวินิจฉัย</button>
    </div>
</form>
<script>
    (() => {
        const form = document.currentScript.previousElementSibling;
        if (! form || form.tagName !== 'FORM') return;
        const comment = form.querySelector('[name=comment]');
        const label = form.querySelector('[data-comment-label]');
        form.querySelectorAll('[data-decision]').forEach((button) => button.addEventListener('click', () => {
            const decision = button.dataset.decision;
            form.querySelector('[name=decision]').value = decision;
            form.querySelector('.sheet').hidden = false;
            form.querySelectorAll('[data-decision]').forEach((item) => item.classList.toggle('is-picked', item === button));
            const needsReason = decision === 'reject';
            comment.required = needsReason;
            comment.placeholder = needsReason
                ? 'ระบุเหตุผลที่ไม่อนุมัติ'
                : 'ไม่บังคับกรอก หากต้องการระบุข้อความประกอบ';
            label.textContent = needsReason
                ? 'เหตุผลที่ไม่อนุมัติ (บังคับ)'
                : 'เหตุผล / ข้อความถึงผู้เกี่ยวข้อง (ไม่บังคับ)';
            if (needsReason) {
                comment.focus();
            }
        }));
    })();
</script>
