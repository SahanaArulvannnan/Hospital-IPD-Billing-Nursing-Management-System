<?php
/**
 * email_modal.inc.php
 * Ultra-clean, minimal modal for emailing generated Excel reports.
 * All SMTP server credentials are securely handled on the server (config.php).
 * Contains only the essential user-facing fields: Recipient Email, Subject, Note.
 */
?>
<style>
/* ── Prevent background scroll when modal is active ── */
body.em-modal-open {
    overflow: hidden !important;
}

/* ── Email Action Button ── */
.btn-mail {
    height: 40px; padding: 0 16px;
    border-radius: 8px; font-size: 13.5px; font-weight: 600;
    cursor: pointer; text-decoration: none;
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    border: none; transition: all .2s; white-space: nowrap;
    background: #4f46e5; color: #ffffff;
    box-shadow: 0 2px 6px rgba(79, 70, 229, 0.25);
}
.btn-mail:hover {
    background: #4338ca;
    box-shadow: 0 4px 12px rgba(79, 70, 229, 0.35);
    transform: translateY(-1px);
    color: #ffffff;
}

/* ── Modal Overlay & Fixed Viewport ── */
.email-modal-overlay {
    position: fixed; inset: 0;
    background: rgba(15, 23, 42, 0.65);
    backdrop-filter: blur(4px);
    display: none; align-items: center; justify-content: center;
    z-index: 99999; padding: 16px;
    overscroll-behavior: contain;
    animation: emFadeIn 0.18s ease-out;
}
.email-modal-overlay.active { display: flex; }

.email-modal-card {
    background: #ffffff;
    border-radius: 14px;
    max-width: 480px; width: 100%;
    max-height: calc(100vh - 40px);
    display: flex; flex-direction: column;
    box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.3), 0 0 0 1px rgba(0, 0, 0, 0.08);
    overflow: hidden;
    margin: auto;
    animation: emSlideUp 0.22s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes emFadeIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes emSlideUp { from { transform: translateY(16px) scale(0.98); opacity: 0; } to { transform: translateY(0) scale(1); opacity: 1; } }

/* ── Header ── */
.email-modal-header {
    padding: 14px 20px;
    border-bottom: 1px solid #e2e8f0;
    display: flex; align-items: center; justify-content: space-between;
    background: #ffffff;
    border-top: 4px solid #4f46e5;
    flex-shrink: 0;
}
.email-modal-header-left { display: flex; align-items: center; gap: 10px; }
.email-modal-icon {
    width: 36px; height: 36px; border-radius: 8px;
    background: #eef2ff; color: #4f46e5;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.email-modal-title h3 { margin: 0; font-size: 15px; font-weight: 700; color: #0f172a; }
.email-modal-title p { margin: 2px 0 0 0; font-size: 12px; color: #64748b; }
.email-modal-close {
    width: 30px; height: 30px; border-radius: 6px; border: none;
    background: transparent; color: #64748b; font-size: 16px;
    cursor: pointer; display: flex; align-items: center; justify-content: center;
    transition: all .15s;
}
.email-modal-close:hover { background: #f1f5f9; color: #0f172a; }

/* ── Form & Scrollable Body ── */
#emailReportForm {
    display: flex; flex-direction: column;
    flex: 1; min-height: 0; overflow: hidden;
}

.email-modal-body {
    padding: 18px 20px;
    overflow-y: auto;
    overscroll-behavior: contain;
    flex: 1; min-height: 0;
    font-size: 13px; color: #334155;
}

/* ── Compact Report Summary Strip ── */
.email-summary-strip {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 9px 12px;
    margin-bottom: 15px;
    display: flex; align-items: center; gap: 8px;
    font-size: 12px; color: #334155;
    flex-wrap: wrap;
}
.email-summary-strip .chip-icon { font-size: 14px; }
.email-summary-strip .chip-title { font-weight: 700; color: #0f172a; }
.email-summary-strip .chip-sep { color: #cbd5e1; }
.email-summary-strip .chip-badge {
    background: #e0e7ff; color: #4338ca;
    padding: 2px 7px; border-radius: 4px; font-weight: 600; font-size: 11.5px;
}
.email-summary-strip .chip-amount {
    background: #dcfce7; color: #15803d;
    padding: 2px 7px; border-radius: 4px; font-weight: 700; font-size: 11.5px;
}

/* ── Form Inputs ── */
.em-form-group { margin-bottom: 14px; }
.em-form-label {
    display: block; font-size: 12px; font-weight: 600; color: #1e293b;
    margin-bottom: 5px;
}
.em-form-label span.req { color: #ef4444; }

.em-form-input, .em-form-textarea {
    width: 100%; box-sizing: border-box;
    padding: 9px 11px;
    border: 1.5px solid #cbd5e1;
    border-radius: 7px; font-size: 13px; font-family: inherit;
    background: #ffffff; color: #0f172a;
    outline: none; transition: border-color .15s, box-shadow .15s;
}
.em-form-input:focus, .em-form-textarea:focus {
    border-color: #4f46e5;
    box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.12);
}

.em-attachment-chip {
    background: #f0fdf4;
    border: 1px solid #86efac;
    border-radius: 7px;
    padding: 8px 12px;
    font-size: 12px; color: #166534;
    display: flex; align-items: center; gap: 8px;
    margin-top: 6px; margin-bottom: 4px;
}

/* ── Alerts ── */
.em-alert {
    padding: 10px 14px; border-radius: 7px; font-size: 12.5px; line-height: 1.4;
    margin-bottom: 14px; display: none; align-items: flex-start; gap: 8px;
}
.em-alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
.em-alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }

/* ── Fixed Footer ── */
.email-modal-footer {
    padding: 12px 20px;
    border-top: 1px solid #e2e8f0;
    background: #f8fafc;
    display: flex; align-items: center; justify-content: flex-end;
    gap: 10px; flex-shrink: 0;
}

.em-btn {
    height: 38px; padding: 0 18px;
    border-radius: 7px; font-size: 13px; font-weight: 600;
    cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    border: none; transition: all .2s;
}
.em-btn-cancel {
    background: #ffffff; color: #475569; border: 1px solid #cbd5e1;
}
.em-btn-cancel:hover { background: #f1f5f9; color: #0f172a; }
.em-btn-submit {
    background: #4f46e5; color: #ffffff;
    box-shadow: 0 2px 6px rgba(79, 70, 229, 0.28);
}
.em-btn-submit:hover { background: #4338ca; }
.em-btn-submit:disabled {
    background: #a5b4fc; cursor: not-allowed; box-shadow: none;
}

/* Spinner */
.em-spinner {
    width: 15px; height: 15px;
    border: 2px solid rgba(255,255,255,0.3);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: emSpin 0.8s linear infinite;
    display: inline-block;
}
@keyframes emSpin { to { transform: rotate(360deg); } }
</style>

<!-- Email Report Modal -->
<div id="emailReportModal" class="email-modal-overlay">
    <div class="email-modal-card">
        <div class="email-modal-header">
            <div class="email-modal-header-left">
                <div class="email-modal-icon">✉️</div>
                <div class="email-modal-title">
                    <h3 id="emModalHeaderTitle">Email Report</h3>
                    <p>Send generated Excel spreadsheet to recipient</p>
                </div>
            </div>
            <button type="button" class="email-modal-close" onclick="closeEmailModal()" title="Close dialog">✕</button>
        </div>

        <form id="emailReportForm" onsubmit="handleSendEmailSubmit(event)">
            <!-- Hidden Fields for Filter Query -->
            <input type="hidden" id="emReportType" name="report_type" value="nursing">
            <input type="hidden" id="emFromDate" name="from_date" value="">
            <input type="hidden" id="emToDate" name="to_date" value="">
            <input type="hidden" id="emSearch" name="search" value="">
            <input type="hidden" id="emDepartment" name="department" value="">
            <input type="hidden" id="emFormat" name="format" value="xls">

            <div class="email-modal-body">
                <!-- Status Feedback Banners -->
                <div id="emAlertError" class="em-alert em-alert-error"></div>
                <div id="emAlertSuccess" class="em-alert em-alert-success"></div>

                <!-- Clean 1-Line Summary Strip -->
                <div class="email-summary-strip">
                    <span class="chip-icon">📊</span>
                    <span class="chip-title" id="emSummaryName">Nursing Report</span>
                    <span class="chip-sep">•</span>
                    <span id="emSummaryPeriod">2026-08-01 to 2026-08-31</span>
                    <span class="chip-sep">•</span>
                    <span class="chip-badge" id="emSummaryRecords">332 rows</span>
                    <span class="chip-amount" id="emSummaryAmount" style="display: none;">₹0</span>
                </div>

                <!-- 1. Recipient Email -->
                <div class="em-form-group">
                    <label class="em-form-label" for="emToEmail">
                        Recipient Email Address <span class="req">*</span>
                    </label>
                    <input type="text" id="emToEmail" name="to_email" class="em-form-input"
                           placeholder="e.g. doctor@hospital.com or hr@hospital.com" required autocomplete="email">
                </div>

                <!-- 2. Subject Line -->
                <div class="em-form-group">
                    <label class="em-form-label" for="emSubject">Subject</label>
                    <input type="text" id="emSubject" name="subject" class="em-form-input"
                           placeholder="Report Subject" required>
                </div>

                <!-- 3. Optional Message / Note -->
                <div class="em-form-group">
                    <label class="em-form-label" for="emCustomNotes">Message / Note (Optional)</label>
                    <textarea id="emCustomNotes" name="custom_notes" rows="2" class="em-form-textarea"
                              placeholder="Add an optional note to include in the email body..."></textarea>
                </div>

                <!-- Attachment Pill -->
                <div class="em-attachment-chip">
                    <span>📎</span>
                    <span>Attached: <strong id="emAttachmentFile">Report.xls</strong> (Excel Spreadsheet)</span>
                </div>
            </div>

            <!-- Fixed Pinned Footer -->
            <div class="email-modal-footer">
                <button type="button" class="em-btn em-btn-cancel" onclick="closeEmailModal()">Cancel</button>
                <button type="submit" id="emSubmitBtn" class="em-btn em-btn-submit">
                    <span id="emSubmitSpinner" class="em-spinner" style="display: none;"></span>
                    <span id="emSubmitIcon">🚀</span>
                    <span id="emSubmitText">Send Email</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
/* ── Clean Email Modal Controller ── */
const EM_STORAGE_KEY_TO = 'hospital_last_email_to';

function openEmailModal(options) {
    options = options || {};
    const reportType  = options.reportType || 'nursing';
    const reportTitle = options.reportTitle || (reportType === 'nursing' ? 'Nursing IPD Billing & Incentive Report' : 'Employee Records Report');
    const fromDate    = options.fromDate || '';
    const toDate      = options.toDate || '';
    const search      = options.search || '';
    const department  = options.department || '';
    const recordCount = options.recordCount || 0;
    const totalAmount = options.totalAmount || null;

    // Set hidden inputs
    document.getElementById('emReportType').value = reportType;
    document.getElementById('emFromDate').value   = fromDate;
    document.getElementById('emToDate').value     = toDate;
    document.getElementById('emSearch').value     = search;
    document.getElementById('emDepartment').value = department;

    // Update compact summary strip
    document.getElementById('emModalHeaderTitle').textContent = reportType === 'nursing' ? 'Email Nursing Excel Report' : 'Email Employee Report';
    document.getElementById('emSummaryName').textContent      = reportType === 'nursing' ? 'Nursing Report' : 'Employee Report';
    document.getElementById('emSummaryPeriod').textContent    = (fromDate && toDate) ? (fromDate + ' to ' + toDate) : 'All Records';
    document.getElementById('emSummaryRecords').textContent   = Number(recordCount).toLocaleString() + ' rows';

    const amtElem = document.getElementById('emSummaryAmount');
    if (totalAmount !== null && totalAmount !== undefined && reportType === 'nursing') {
        amtElem.style.display = 'inline-block';
        amtElem.textContent = '₹' + Number(totalAmount).toLocaleString();
    } else {
        amtElem.style.display = 'none';
    }

    // Set file attachment chip
    const periodFileStr = (fromDate && toDate) ? `${fromDate}_to_${toDate}` : 'all';
    const fileBase = reportType === 'nursing' ? 'Nursing_Report' : 'Employee_Report';
    document.getElementById('emAttachmentFile').textContent = `${fileBase}_${periodFileStr}.xls`;

    // Smart pre-filled subject
    const periodStr = (fromDate && toDate) ? ` [${fromDate} to ${toDate}]` : '';
    document.getElementById('emSubject').value = `${reportTitle}${periodStr}`;

    // Clear optional note
    document.getElementById('emCustomNotes').value = '';

    // Load saved recipient email
    try {
        const savedTo = localStorage.getItem(EM_STORAGE_KEY_TO);
        if (savedTo && !document.getElementById('emToEmail').value) {
            document.getElementById('emToEmail').value = savedTo;
        }
    } catch(e) {}

    // Hide any previous alerts
    hideAlert('emAlertError');
    hideAlert('emAlertSuccess');
    setSubmitLoading(false);

    // Prevent background scroll
    document.body.classList.add('em-modal-open');

    // Show modal
    const modal = document.getElementById('emailReportModal');
    modal.style.display = 'flex';
    modal.classList.add('active');

    // Focus To field
    setTimeout(() => {
        document.getElementById('emToEmail').focus();
    }, 80);
}

function closeEmailModal() {
    const modal = document.getElementById('emailReportModal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.style.display = 'none';
    // Re-enable background scrolling
    document.body.classList.remove('em-modal-open');
}

function showAlert(elemId, htmlContent) {
    const el = document.getElementById(elemId);
    if (!el) return;
    el.innerHTML = htmlContent;
    el.style.display = 'flex';
}

function hideAlert(elemId) {
    const el = document.getElementById(elemId);
    if (!el) return;
    el.style.display = 'none';
    el.innerHTML = '';
}

function setSubmitLoading(isLoading) {
    const btn     = document.getElementById('emSubmitBtn');
    const spinner = document.getElementById('emSubmitSpinner');
    const icon    = document.getElementById('emSubmitIcon');
    const text    = document.getElementById('emSubmitText');

    if (isLoading) {
        btn.disabled = true;
        spinner.style.display = 'inline-block';
        icon.style.display    = 'none';
        text.textContent      = 'Sending...';
    } else {
        btn.disabled = false;
        spinner.style.display = 'none';
        icon.style.display    = 'inline-block';
        text.textContent      = 'Send Email';
    }
}

async function handleSendEmailSubmit(e) {
    e.preventDefault();
    hideAlert('emAlertError');
    hideAlert('emAlertSuccess');

    const form = document.getElementById('emailReportForm');
    const formData = new FormData(form);

    const toEmail = document.getElementById('emToEmail').value.trim();
    if (!toEmail) {
        showAlert('emAlertError', '<strong>Error:</strong> Please enter a recipient email address.');
        return;
    }

    setSubmitLoading(true);

    try {
        const response = await fetch('send_report_email.php', {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (data.success) {
            try {
                localStorage.setItem(EM_STORAGE_KEY_TO, toEmail);
            } catch(e) {}

            showAlert('emAlertSuccess', `
                <div style="display: flex; gap: 8px; align-items: center;">
                    <span style="font-size: 18px;">✅</span>
                    <div>
                        <strong>Success!</strong> ${data.message}
                    </div>
                </div>
            `);

            setSubmitLoading(false);

            // Auto-close after 2.2 seconds
            setTimeout(() => {
                closeEmailModal();
            }, 2200);

        } else {
            setSubmitLoading(false);
            showAlert('emAlertError', `<strong>Delivery Error:</strong> ${data.message || 'Could not send email.'}`);
        }

    } catch (err) {
        setSubmitLoading(false);
        showAlert('emAlertError', `<strong>Server Error:</strong> ${err.message || 'Could not reach server.'}`);
    }
}

// Close on Escape or click outside
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeEmailModal();
    }
});
document.addEventListener('click', function(e) {
    const modal = document.getElementById('emailReportModal');
    if (modal && e.target === modal) {
        closeEmailModal();
    }
});
</script>
