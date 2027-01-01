// Shared prototype state: campaigns, simulated progress, dialogs and toasts. Kept in this browser only.
import { ASSIGNMENTS, boot, buildCampaigns, buildCustomers, ineligibility } from './data';
import { clock, contactRecords, contactResult, formatDate, formatDateTime, formatTime, isVoice, metrics, money, percent, tally, tallyAll } from './results';

const STORAGE_KEY = 'nexora.call-centre.prototype.v1';
const TICK = 500;
const BACKGROUND_INTERVAL = 15000;

const TONES = {
    neutral: 'border-ink-200 bg-ink-50 text-ink-600',
    brand: 'border-brand-primary/40 bg-brand-soft text-brand-dark',
    info: 'border-sky-200 bg-sky-50 text-sky-800',
    success: 'border-green-200 bg-green-50 text-green-800',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    danger: 'border-red-200 bg-red-50 text-red-800',
};
const STATUS_TONES = {
    Draft: 'neutral', Scheduled: 'info', Active: 'success', Paused: 'warning', Completed: 'brand', Cancelled: 'neutral', Failed: 'danger',
    Delivered: 'success', Opened: 'success', Read: 'success', Answered: 'info', 'No Answer': 'neutral', Busy: 'warning',
    Dialling: 'neutral', Ringing: 'warning', 'In call': 'success',
    'Promise to Pay': 'success', 'Information Requested': 'info', 'Amount Disputed': 'danger', 'Callback Requested': 'warning', 'Message Played': 'success', 'Message Partly Played': 'warning',
};

const load = () => {
    try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY));
        return Array.isArray(saved?.campaigns) ? saved : null;
    } catch {
        return null;
    }
};
/** When each simulated line opened, so live call timers count up steadily. */
const lineOpened = new Map();
const plain = value => JSON.parse(JSON.stringify(value));

export const createStore = () => {
    const saved = load();
    const anchor = saved?.anchor ?? Date.now();
    const customers = buildCustomers(anchor);
    return {
        /** Every campaign, so IDs stay unique and both sections keep running. Pages read `sectionCampaigns`. */
        campaigns: saved?.campaigns ?? buildCampaigns(customers, anchor),
        anchor,
        customers: Object.freeze(customers),
        customerById: Object.freeze(Object.fromEntries(customers.map(item => [item.id, item]))),
        assignments: ASSIGNMENTS,
        channels: boot.channels,
        now: Date.now(),
        speed: 1,
        focus: null,
        toasts: [],
        confirmation: null,
        campaignView: null,
        callView: null,
        callTab: 'details',
        customerView: null,

        init() {
            const credit = {};
            const flash = saved?.flash;
            if (flash) this.toast(flash);
            this.persist();
            setInterval(() => this.tick(credit), TICK);
        },

        // Formatting used directly in the Blade views.
        money, clock, percent, metrics, formatDate, formatDateTime, formatTime, isVoice,
        tone(label) { return TONES[STATUS_TONES[label] ?? label] ?? TONES.neutral; },
        channelLabel(channel) { return this.channels[channel]?.label ?? ''; },
        assignmentName(id) { return this.assignments.find(item => item.id === id)?.name ?? ''; },
        scheduleLabel(campaign) { return campaign.scheduleAt ? formatDateTime(campaign.scheduleAt) : 'Not scheduled'; },

        // Reading.
        inSection(channel) { return isVoice(channel) === (boot.section === 'calls'); },
        get sectionChannels() { return Object.keys(this.channels).filter(channel => this.inSection(channel)); },
        get sectionCampaigns() { return this.campaigns.filter(item => this.inSection(item.channel)); },
        find(id) { return this.campaigns.find(item => item.id === id) ?? null; },
        /** Looks up an ID from the page address, ignoring campaigns of the other section. */
        findInSection(id) { return this.sectionCampaigns.find(item => item.id === id) ?? null; },
        ofChannel(channel) { return this.campaigns.filter(item => item.channel === channel); },
        tally, tallyAll,
        progress(campaign) { return Math.round(percent(campaign.log.length, campaign.recipients.length)); },
        records(campaigns) { return campaigns.flatMap(item => contactRecords(item, this.customerById)).sort((a, b) => b.at - a.at); },
        get calls() { return this.records(this.campaigns.filter(item => isVoice(item.channel))); },
        get activity() {
            const updates = this.sectionCampaigns.flatMap(item => item.events.map(event => ({ ...event, campaignId: item.id, name: item.name, channel: item.channel })));
            return updates.sort((a, b) => b.at - a.at);
        },
        get emailsToday() {
            const today = formatDate(this.now);
            return this.ofChannel('email').reduce((sum, item) => sum + item.log.filter(at => formatDate(at) === today).length, 0);
        },
        /** Calls currently on the line. The dialler works several numbers at once. */
        inFlight(campaign) {
            if (!campaign || campaign.status !== 'Active' || !isVoice(campaign.channel)) return [];
            const lines = campaign.channel === 'smart-dialer' ? Number(campaign.config.concurrent) : 1;
            const position = campaign.log.length;
            return campaign.recipients.slice(position, position + lines).map(customerId => {
                const key = `${campaign.id}:${customerId}`;
                if (!lineOpened.has(key)) lineOpened.set(key, this.now);
                const seconds = Math.floor((this.now - lineOpened.get(key)) / 1000 * this.speed);
                const connected = seconds >= 2 && contactResult(campaign, customerId).duration > 0;
                return { id: key, at: this.now, customer: this.customerById[customerId], state: connected ? 'In call' : seconds < 1 ? 'Dialling' : 'Ringing', duration: connected ? seconds - 1 : 0, live: true };
            });
        },
        can(action, campaign) {
            return {
                edit: ['Draft', 'Scheduled'], start: ['Draft', 'Scheduled'], pause: ['Active'], resume: ['Paused'],
                cancel: ['Draft', 'Scheduled', 'Active', 'Paused'],
            }[action].includes(campaign.status);
        },

        // Changing campaigns.
        nextId() {
            const last = Math.max(0, ...this.campaigns.map(item => Number(item.id.slice(-4))));
            return `CMP-26-${String(last + 1).padStart(4, '0')}`;
        },
        record(campaign, text, tone = 'neutral') { campaign.events.push({ at: Date.now(), text, tone }); },
        save(form, status) {
            const details = {
                name: form.name.trim(), description: form.description.trim(), channel: form.channel, assignment: form.assignment,
                recipients: [...form.recipients], config: plain(form.configs[form.channel]), scheduleAt: form.scheduleAt, status,
            };
            // A file chosen in this browser cannot be reopened after the page changes.
            if (details.config.audio) details.config.audio.url = null;
            const existing = form.id && this.find(form.id);
            if (existing) {
                Object.assign(existing, details);
                this.record(existing, 'updated');
            } else {
                this.campaigns.unshift({ id: this.nextId(), createdBy: boot.user, createdAt: Date.now(), log: [], events: [{ at: Date.now(), text: 'created', tone: 'neutral' }], ...details });
            }
            const campaign = existing || this.campaigns[0];
            if (status === 'Active') this.begin(campaign);
            if (status === 'Scheduled') this.record(campaign, `scheduled for ${formatDateTime(campaign.scheduleAt)}`, 'info');
            this.persist();
            return campaign;
        },
        begin(campaign) {
            campaign.status = 'Active';
            campaign.scheduleAt = Date.now();
            this.record(campaign, 'started', 'success');
        },
        start(campaign) {
            if (!campaign.name || !campaign.recipients.length) {
                this.toast('Complete the draft and choose recipients before starting it.', 'warning');
                return;
            }
            this.ask({
                title: `Start ${campaign.name}?`, message: `The simulation will contact ${campaign.recipients.length} mock customers by ${this.channelLabel(campaign.channel)}. Nothing is really sent or dialled.`, confirmLabel: 'Start campaign',
                run: () => { this.begin(campaign); this.persist(); this.toast(`${campaign.name} started.`); },
            });
        },
        pause(campaign) {
            campaign.status = 'Paused';
            this.record(campaign, 'paused', 'warning');
            this.persist();
            this.toast(`${campaign.name} paused at ${this.progress(campaign)}%.`, 'warning');
        },
        resume(campaign) {
            lineOpened.clear();
            campaign.status = 'Active';
            this.record(campaign, 'resumed', 'success');
            this.persist();
            this.toast(`${campaign.name} resumed.`);
        },
        cancel(campaign) {
            const running = campaign.log.length > 0;
            this.ask({
                title: `${running ? 'Stop' : 'Cancel'} ${campaign.name}?`, tone: 'danger', confirmLabel: running ? 'Stop campaign' : 'Cancel campaign', cancelLabel: 'Keep campaign',
                message: running ? `${campaign.recipients.length - campaign.log.length} customers will not be contacted. Existing results are kept.` : 'The campaign will not run. You can still duplicate it later.',
                run: () => { campaign.status = 'Cancelled'; this.record(campaign, 'cancelled'); this.persist(); this.toast(`${campaign.name} cancelled.`, 'warning'); },
            });
        },
        duplicate(campaign) {
            const copy = { ...plain(campaign), id: this.nextId(), name: `${campaign.name} (Copy)`, status: 'Draft', scheduleAt: null, createdBy: boot.user, createdAt: Date.now(), log: [], events: [{ at: Date.now(), text: `created from ${campaign.id}`, tone: 'neutral' }] };
            this.campaigns.unshift(copy);
            this.persist();
            this.toast(`${copy.id} created as a draft copy.`);
            return copy;
        },
        editUrl(campaign) { return `${boot.urls.create}?edit=${campaign.id}`; },
        channelUrl(channel, query = '') { return boot.urls.channel.replace('__channel__', channel) + query; },
        reset() {
            this.ask({
                title: 'Reset the demo data?', message: 'Campaigns you created or changed in this browser will be replaced with the original sample data.', tone: 'danger', confirmLabel: 'Reset demo data',
                run: () => { localStorage.removeItem(STORAGE_KEY); location.reload(); },
            });
        },

        // Simulation.
        interval(campaign) {
            if (this.focus !== campaign.id) return BACKGROUND_INTERVAL;
            if (!isVoice(campaign.channel)) return 700 / this.speed;
            if (campaign.channel === 'smart-dialer') return (6000 + campaign.config.interval * 100) / campaign.config.concurrent / this.speed;
            return 2500 / this.speed;
        },
        tick(credit) {
            this.now = Date.now();
            let changed = false;
            this.campaigns.forEach(campaign => {
                if (campaign.status === 'Scheduled' && campaign.scheduleAt <= this.now) {
                    this.begin(campaign);
                    if (this.inSection(campaign.channel)) this.toast(`${campaign.name} started on schedule.`);
                    changed = true;
                }
                if (campaign.status !== 'Active') return;
                const interval = this.interval(campaign);
                credit[campaign.id] = (credit[campaign.id] ?? 0) + TICK;
                while (credit[campaign.id] >= interval && campaign.log.length < campaign.recipients.length) {
                    credit[campaign.id] -= interval;
                    campaign.log.push(this.now);
                    changed = true;
                }
                if (campaign.log.length >= campaign.recipients.length) {
                    campaign.status = 'Completed';
                    this.record(campaign, 'completed', 'brand');
                    if (this.inSection(campaign.channel)) this.toast(`${campaign.name} completed.`);
                    changed = true;
                }
            });
            if (changed) this.persist();
        },
        persist(flash = null) {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({ anchor: this.anchor, campaigns: this.campaigns, flash }));
            } catch {
                // Private browsing can block storage; the prototype then keeps its state for this page only.
            }
        },

        // Dialogs and toasts.
        ask(options) { this.confirmation = { confirmLabel: 'Confirm', cancelLabel: 'Cancel', tone: 'primary', ...options }; },
        confirm() {
            const { run } = this.confirmation;
            this.confirmation = null;
            run();
        },
        toast(message, tone = 'success') {
            const id = `${Date.now()}-${this.toasts.length}`;
            this.toasts.push({ id, message, tone });
            setTimeout(() => this.dismiss(id), 4500);
        },
        dismiss(id) { this.toasts = this.toasts.filter(item => item.id !== id); },
        openCampaign(id) { this.campaignView = id; },
        openCall(record, tab = 'details') { this.callView = record; this.callTab = tab; },
        openCustomer(id) { this.customerView = id; },
        ineligibility,
    };
};

