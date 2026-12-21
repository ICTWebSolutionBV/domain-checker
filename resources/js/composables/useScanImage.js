import { ref, watch } from 'vue'
import logoUrl from '../../images/logo-ictwebsolution.png'
import { checks, formatShortDate, statusMeta, verdictMeta } from './useMailCheckMeta'
import { intlLocale, t } from './useMailCheckI18n'

/**
 * Draws a scan as one square summary card (PNG) to paste into a quote or send
 * via WhatsApp. Plain Canvas 2D on purpose: html-to-image and SVG
 * foreignObject taint the canvas in Safari, so toBlob would fail there.
 *
 * The card is 1080×1080 drawn at 2× so it stays sharp when pasted at
 * 10–17 cm on A4. Always light, whatever the page theme is.
 *
 *   const { render } = useScanImage()
 *   const blob = await render(scan)             // logo as set by showLogo
 *   const blob = await render(scan, { logo: false })
 *   const blob = await render(scan, { compact: true })  // 750×300 landscape card
 */

const LOGO_KEY = 'mailcheck.showLogo'

/** Shared "with logo" preference (image and advice letter), default on, remembered per browser. */
export const showLogo = ref(true)
try {
    showLogo.value = localStorage.getItem(LOGO_KEY) !== '0'
} catch {
    // Storage blocked: keep the default.
}
watch(showLogo, (on) => {
    try {
        localStorage.setItem(LOGO_KEY, on ? '1' : '0')
    } catch {
        // Not remembered, still works for this page view.
    }
})

const SIZE = 1080
const SCALE = 2
const PAD = 72
const INNER = SIZE - PAD * 2
const FONT = '"Instrument Sans", ui-sans-serif, system-ui, sans-serif'

const C = {
    ink: '#111827',
    body: '#374151',
    muted: '#6b7280',
    line: '#e5e7eb',
    track: '#f3f4f6',
    panel: '#f9fafb',
    emerald: { fill: '#10b981', text: '#047857' },
    amber: { fill: '#f59e0b', text: '#b45309' },
    red: { fill: '#ef4444', text: '#b91c1c' },
    gray: { fill: '#9ca3af', text: '#4b5563' },
    sky: { fill: '#0ea5e9', text: '#0369a1' },
}

const scoreTone = (score) => (score < 5 ? 'red' : score < 8 ? 'amber' : 'emerald')
const severityTone = { critical: 'red', warning: 'amber' }
const severityRank = { critical: 0, warning: 1 }

const font = (weight, px) => `${weight} ${px}px ${FONT}`

function dateLabel(iso) {
    return new Intl.DateTimeFormat(intlLocale(), {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Europe/Amsterdam',
    }).format(iso ? new Date(iso) : new Date())
}

/** Cuts text to maxWidth, ending in "…" when it had to cut. */
function fit(ctx, text, maxWidth) {
    if (ctx.measureText(text).width <= maxWidth) return text
    let s = text
    while (s.length > 1 && ctx.measureText(s.trimEnd() + '…').width > maxWidth) s = s.slice(0, -1)
    // Prefer ending on a whole word, without a dangling comma.
    const space = s.lastIndexOf(' ')
    if (space > s.length * 0.6) s = s.slice(0, space)
    return s.replace(/[\s,;:–-]+$/, '') + '…'
}

/** Word-wraps into at most maxLines lines; the last one is cut with "…" if text remains. */
function wrap(ctx, text, maxWidth, maxLines) {
    const words = text.split(/\s+/)
    const lines = []
    let line = ''
    for (let i = 0; i < words.length; i++) {
        const next = line ? `${line} ${words[i]}` : words[i]
        if (ctx.measureText(next).width <= maxWidth || !line) {
            line = next
            continue
        }
        if (lines.length === maxLines - 1) {
            lines.push(fit(ctx, `${line} ${words.slice(i).join(' ')}`, maxWidth))
            return lines
        }
        lines.push(line)
        line = words[i]
    }
    lines.push(fit(ctx, line, maxWidth))
    return lines
}

/** Largest font size (from max down to min) at which text fits; falls back to cutting it. */
function fitSize(ctx, text, weight, max, min, maxWidth) {
    let px = max
    ctx.font = font(weight, px)
    while (px > min && ctx.measureText(text).width > maxWidth) ctx.font = font(weight, --px)
    return fit(ctx, text, maxWidth)
}

/** Status symbol as a shape, so the state never depends on colour alone. */
function drawSymbol(ctx, status, x, y, r) {
    const tone = C[statusMeta(status).tone]
    ctx.save()
    ctx.lineWidth = r * 0.22
    ctx.lineCap = 'round'
    ctx.lineJoin = 'round'
    ctx.strokeStyle = tone.fill
    ctx.fillStyle = tone.fill
    const circle = () => {
        ctx.beginPath()
        ctx.arc(x, y, r, 0, Math.PI * 2)
    }

    if (status === 'ok' || status === 'warning' || status === 'critical') {
        circle()
        ctx.fill()
        ctx.strokeStyle = '#fff'
        ctx.fillStyle = '#fff'
        ctx.beginPath()
        if (status === 'ok') {
            ctx.moveTo(x - r * 0.45, y + r * 0.02)
            ctx.lineTo(x - r * 0.12, y + r * 0.35)
            ctx.lineTo(x + r * 0.48, y - r * 0.32)
            ctx.stroke()
        } else if (status === 'warning') {
            ctx.moveTo(x, y - r * 0.5)
            ctx.lineTo(x, y + r * 0.12)
            ctx.stroke()
            ctx.beginPath()
            ctx.arc(x, y + r * 0.45, r * 0.13, 0, Math.PI * 2)
            ctx.fill()
        } else {
            const d = r * 0.36
            ctx.moveTo(x - d, y - d)
            ctx.lineTo(x + d, y + d)
            ctx.moveTo(x + d, y - d)
            ctx.lineTo(x - d, y + d)
            ctx.stroke()
        }
    } else if (status === 'not_found') {
        // Half circle: found nothing, but it may exist under a name we do not know.
        circle()
        ctx.lineWidth = r * 0.16
        ctx.stroke()
        ctx.beginPath()
        ctx.arc(x, y, r, Math.PI / 2, (Math.PI * 3) / 2)
        ctx.closePath()
        ctx.fill()
    } else if (status === 'not_set') {
        ctx.lineWidth = r * 0.16
        ctx.setLineDash([r * 0.42, r * 0.32])
        circle()
        ctx.stroke()
    } else {
        // error: could not check. Circle with a slash, grey, never red.
        ctx.lineWidth = r * 0.16
        circle()
        ctx.stroke()
        const d = r * 0.7
        ctx.beginPath()
        ctx.moveTo(x - d, y + d)
        ctx.lineTo(x + d, y - d)
        ctx.stroke()
    }
    ctx.restore()
}

function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath()
    ctx.roundRect(x, y, w, h, r)
}

/**
 * The findings that count for the verdict (major critical and warning), worst first: the title plus the first
 * sentence of the client advice. Info points stay out: their advice ("we will try again") means nothing on its own.
 */
export function topActions(scan, n = 3) {
    return (scan.findings ?? [])
        .filter((f) => !f.is_minor && f.severity in severityRank)
        .sort((a, b) => severityRank[a.severity] - severityRank[b.severity])
        .slice(0, n)
        .map((f) => ({
            tone: severityTone[f.severity],
            title: f.title,
            advice: f.advice_customer?.match(/^.*?[.!?](?=\s|$)/)?.[0] ?? f.advice_customer ?? '',
        }))
}

let logoPromise = null
function loadLogo() {
    logoPromise ??= new Promise((resolve, reject) => {
        const img = new window.Image()
        img.onload = () => resolve(img)
        img.onerror = () => reject(new Error('logo'))
        img.src = logoUrl
    })
    return logoPromise
}

/** White card with the brand band on top, drawn at SCALE; fonts are loaded first. */
async function createCard(width, height, band) {
    await Promise.all(['400', '500', '600', '700'].map((w) => document.fonts.load(font(w, 32))))
    const canvas = document.createElement('canvas')
    canvas.width = width * SCALE
    canvas.height = height * SCALE
    const ctx = canvas.getContext('2d')
    ctx.scale(SCALE, SCALE)
    ctx.textBaseline = 'alphabetic'

    ctx.fillStyle = '#fff'
    ctx.fillRect(0, 0, width, height)
    ctx.fillStyle = '#4f46e5'
    ctx.fillRect(0, 0, width, band)
    return { canvas, ctx }
}

function toPng(canvas) {
    return new Promise((resolve, reject) =>
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('toBlob'))), 'image/png'),
    )
}

/** Score ring; k scales the whole ring (1 = radius 74). */
function drawRing(ctx, score, cx, cy, k = 1) {
    ctx.lineWidth = 18 * k
    ctx.lineCap = 'round'
    ctx.strokeStyle = C.track
    ctx.beginPath()
    ctx.arc(cx, cy, 74 * k, 0, Math.PI * 2)
    ctx.stroke()
    if (score > 0) {
        ctx.strokeStyle = C[scoreTone(score)].fill
        ctx.beginPath()
        ctx.arc(cx, cy, 74 * k, -Math.PI / 2, -Math.PI / 2 + (Math.PI * 2 * Math.min(score, 10)) / 10)
        ctx.stroke()
    }
    ctx.textAlign = 'center'
    ctx.fillStyle = C.ink
    ctx.font = font(700, 54 * k)
    ctx.fillText(score.toLocaleString(intlLocale(), { maximumFractionDigits: 1 }), cx, cy + 12 * k)
    ctx.font = font(500, 26 * k)
    ctx.fillStyle = C.muted
    ctx.fillText(t('van 10', '/ 10'), cx, cy + 44 * k)
    ctx.textAlign = 'left'
}

const statusWord = (scan, status) =>
    scan.is_parked && status === 'not_set' ? t('N.v.t.', 'N/A') : statusMeta(status).label

const adviceHeading = (scan) =>
    scan.is_parked
        ? t('Dit domein mailt niet. Wat wij adviseren:', 'This domain sends no mail. What we advise:')
        : t('Wat wij adviseren', 'What we advise')

const nothingUrgent = () => t('Niets dringends: de basis is in orde.', 'Nothing urgent: the basics are in order.')

const footerText = (scan) =>
    `${t('Gecontroleerd door', 'Checked by')} ICTWebSolution B.V. · ${formatShortDate(scan.scanned_at)} · help@ictwebsolution.nl`

function draw(scan, { logo = showLogo.value, compact = false } = {}) {
    return compact ? drawCompact(scan, logo) : drawSquare(scan, logo)
}

/** Landscape card: at full A4 text width it is under 7 cm high, so it rarely forces a page break. */
async function drawCompact(scan, withLogo) {
    const W = 750
    const P = 24
    const panelX = 484
    const leftW = panelX - P - 20
    // No footer without the logo, so no empty strip either.
    const { canvas, ctx } = await createCard(W, withLogo ? 300 : 272, 5)
    const logo = withLogo ? await loadLogo().catch(() => null) : null

    // ── Header ──
    if (logo) ctx.drawImage(logo, W - P - 120, 22, 120, 30)
    ctx.fillStyle = C.ink
    ctx.fillText(fitSize(ctx, scan.domain, 700, 26, 16, W - P * 2 - (withLogo ? 140 : 0)), P, 39)
    ctx.font = font(400, 13)
    ctx.fillStyle = C.muted
    ctx.fillText(`${t('Mailbeveiliging', 'Email security')} · ${dateLabel(scan.scanned_at)}`, P, 59)
    ctx.fillStyle = C.line
    ctx.fillRect(P, 70, W - P * 2, 1)

    // ── Score ring + verdict ──
    const cy = 120
    drawRing(ctx, scan.score, P + 37, cy, 0.45)
    const vx = P + 90
    const vw = P + leftW - vx
    ctx.font = font(400, 13.5)
    const sentence = wrap(ctx, scan.verdict_sentence ?? '', vw, 3)
    const verdict = verdictMeta(scan.verdict)
    let vy = cy - (24 + sentence.length * 18) / 2 + 17
    ctx.fillStyle = C[verdict.tone].text
    ctx.fillText(fitSize(ctx, verdict.label, 700, 20, 15, vw), vx, vy)
    ctx.font = font(400, 13.5)
    ctx.fillStyle = C.body
    vy += 3
    sentence.forEach((line) => ctx.fillText(line, vx, (vy += 18)))

    // ── What to do: titles only ──
    let ay = 185
    ctx.font = font(600, 13)
    ctx.fillStyle = C.muted
    ctx.fillText(adviceHeading(scan), P, ay)
    const actions = topActions(scan)
    if (!actions.length) {
        ctx.font = font(500, 14)
        ctx.fillStyle = C.emerald.text
        ctx.fillText(nothingUrgent(), P, ay + 24)
    }
    actions.forEach((a, i) => {
        ay += 24
        ctx.fillStyle = C[a.tone].fill
        ctx.beginPath()
        ctx.arc(P + 9, ay - 5, 9, 0, Math.PI * 2)
        ctx.fill()
        ctx.fillStyle = '#fff'
        ctx.font = font(700, 12)
        ctx.textAlign = 'center'
        ctx.fillText(String(i + 1), P + 9, ay - 0.7)
        ctx.textAlign = 'left'
        ctx.fillStyle = C.ink
        ctx.fillText(fitSize(ctx, a.title, 600, 14, 12, leftW - 27), P + 27, ay)
    })

    // ── Protocols: one column of eight ──
    const rowH = 22
    const gridY = 82
    ctx.fillStyle = C.panel
    roundRect(ctx, panelX, gridY - 4, W - P - panelX, rowH * checks.length + 8, 8)
    ctx.fill()
    checks.forEach((check, i) => {
        const mid = gridY + i * rowH + rowH / 2
        const status = scan.checks?.[check.key]?.status ?? 'error'
        drawSymbol(ctx, status, panelX + 18, mid, 7)
        ctx.font = font(600, 13.5)
        ctx.fillStyle = C.ink
        ctx.fillText(check.label, panelX + 34, mid + 4.5)
        ctx.font = font(500, 13)
        ctx.fillStyle = C[statusMeta(status).tone].text
        ctx.textAlign = 'right'
        ctx.fillText(statusWord(scan, status), W - P - 12, mid + 4.5)
        ctx.textAlign = 'left'
    })

    if (withLogo) {
        ctx.fillStyle = C.line
        ctx.fillRect(P, 270, W - P * 2, 1)
        ctx.font = font(400, 12)
        ctx.fillStyle = C.muted
        ctx.fillText(footerText(scan), P, 288)
    }

    return toPng(canvas)
}

async function drawSquare(scan, withLogo) {
    const { canvas, ctx } = await createCard(SIZE, SIZE, 10)
    const logo = withLogo ? await loadLogo().catch(() => null) : null

    const date = dateLabel(scan.scanned_at)

    // ── Header: logo + what this is (without logo: title and date on the left) ──
    let y = 56
    if (withLogo) {
        if (logo) ctx.drawImage(logo, PAD, y, 224, 56)
        ctx.textAlign = 'right'
    }
    const hx = withLogo ? SIZE - PAD : PAD
    ctx.font = font(600, withLogo ? 28 : 34)
    ctx.fillStyle = C.ink
    ctx.fillText(t('Mailbeveiliging', 'Email security'), hx, y + (withLogo ? 22 : 24))
    ctx.font = font(400, 26)
    ctx.fillStyle = C.muted
    ctx.fillText(date, hx, y + (withLogo ? 56 : 58))
    ctx.textAlign = 'left'

    // ── Domain ──
    y = 190
    ctx.fillStyle = C.ink
    ctx.fillText(fitSize(ctx, scan.domain, 700, 68, 40, INNER), PAD, y)

    ctx.fillStyle = C.line
    ctx.fillRect(PAD, 220, INNER, 2)

    // ── Score ring + verdict ──
    const ringR = 74
    const cx = PAD + ringR + 6
    const cy = 250 + ringR
    drawRing(ctx, scan.score, cx, cy)

    const vx = cx + ringR + 52
    const vw = SIZE - PAD - vx
    const verdict = verdictMeta(scan.verdict)
    ctx.fillStyle = C[verdict.tone].text
    const verdictText = fitSize(ctx, verdict.label, 700, 44, 34, vw)
    ctx.font = font(400, 28)
    const sentence = wrap(ctx, scan.verdict_sentence ?? '', vw, 3)
    const blockH = 44 + 12 + sentence.length * 37
    let vy = cy - blockH / 2 + 38
    ctx.font = font(700, 44)
    ctx.fillStyle = C[verdict.tone].text
    ctx.fillText(verdictText, vx, vy)
    ctx.font = font(400, 28)
    ctx.fillStyle = C.body
    sentence.forEach((line) => {
        vy += 37
        ctx.fillText(line, vx, vy + 4)
    })

    // ── Protocols: two columns of four ──
    const gridY = 424
    const rowH = 54
    const gap = 24
    const colW = (INNER - gap) / 2
    ctx.fillStyle = C.panel
    roundRect(ctx, PAD - 8, gridY - 10, INNER + 16, rowH * 4 + 20, 20)
    ctx.fill()
    checks.forEach((check, i) => {
        const col = i < 4 ? 0 : 1
        const row = i % 4
        const x = PAD + col * (colW + gap) + 12
        const rowMid = gridY + row * rowH + rowH / 2
        const status = scan.checks?.[check.key]?.status ?? 'error'
        const meta = statusMeta(status)
        drawSymbol(ctx, status, x + 16, rowMid, 16)

        ctx.font = font(600, 28)
        ctx.fillStyle = C.ink
        ctx.fillText(check.label, x + 48, rowMid + 10)
        const labelW = ctx.measureText(check.label).width

        const word = statusWord(scan, status)
        ctx.fillStyle = C[meta.tone].text
        ctx.textAlign = 'right'
        ctx.fillText(fitSize(ctx, word, 500, 26, 26, colW - 12 - 48 - labelW - 16), x + colW - 12, rowMid + 9)
        ctx.textAlign = 'left'

        if (row < 3) {
            ctx.fillStyle = C.line
            ctx.fillRect(x, gridY + (row + 1) * rowH, colW - 12, 1.5)
        }
    })

    // ── What to do ──
    let ay = 686
    ctx.font = font(600, 26)
    ctx.fillStyle = C.muted
    ctx.fillText(adviceHeading(scan), PAD, ay)
    const actions = topActions(scan)
    if (!actions.length) {
        ay += 50
        ctx.font = font(500, 30)
        ctx.fillStyle = C.emerald.text
        ctx.fillText(nothingUrgent(), PAD, ay)
    }
    // Each action is a title line plus at most one advice line; worst case (3 × 2) ends at ~945, above the footer rule.
    actions.forEach((a, i) => {
        ay += i ? 50 : 48
        const bx = PAD + 19
        ctx.fillStyle = C[a.tone].fill
        ctx.beginPath()
        ctx.arc(bx, ay - 10, 19, 0, Math.PI * 2)
        ctx.fill()
        ctx.fillStyle = '#fff'
        ctx.font = font(700, 26)
        ctx.textAlign = 'center'
        ctx.fillText(String(i + 1), bx, ay - 1)
        ctx.textAlign = 'left'
        ctx.font = font(700, 29)
        ctx.fillStyle = C.ink
        ctx.fillText(fit(ctx, a.title, INNER - 56), PAD + 56, ay)
        // The advice only when it fits on its line: a cut-off sentence reads worse than the title alone.
        if (a.advice && fitSize(ctx, a.advice, 400, 27, 23, INNER - 56) === a.advice) {
            ay += 37
            ctx.fillStyle = C.body
            ctx.fillText(a.advice, PAD + 56, ay)
        }
    })

    // ── Footer: who checked it; without the logo the image stays neutral ──
    if (withLogo) {
        ctx.fillStyle = C.line
        ctx.fillRect(PAD, 972, INNER, 2)
        ctx.fillStyle = C.muted
        ctx.fillText(fitSize(ctx, footerText(scan), 400, 26, 26, INNER), PAD, 1020)
    }

    return toPng(canvas)
}

export function useScanImage() {
    return { render: draw }
}
