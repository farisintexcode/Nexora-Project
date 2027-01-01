// Alpine components for the Call Centre and Communications prototype pages. State they share lives in the "cc" store.
import { AI_SCRIPTS, boot, CALL_STATUSES, chance, DAILY_EMAIL_LIMIT, defaultConfig, ineligibility, LANGUAGES, PLACEHOLDERS, SAMPLE_AUDIO, STATUSES, TEMPLATES, VOICES } from './data';
import { CALL_OUTCOMES, clock, conversation, fillPlaceholders, formatDate, handlingMode, isVoice, percent, SCENARIOS, transcriptOf } from './results';

const DAY = 86400000;
const localIso = value => {
    const date = new Date(value);
    const shifted = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return shifted.toISOString().slice(0, 16);
};
const queryParam = name => new URLSearchParams(location.search).get(name);
const inRange = (value, from, until) => {
    if (!from && !until) return true;
    if (!value) return false;
    const day = localIso(value).slice(0, 10);
    return (!from || day >= from) && (!until || day <= until);
};

/** Client-side paging shared by every table. Expects the component to provide `rows`. */
const paging = perPage => ({
    page: 1,
    perPage,
    get pageCount() { return Math.max(1, Math.ceil(this.rows.length / this.perPage)); },
    get currentPage() { return Math.min(this.page, this.pageCount); },
    get pageRows() { return this.rows.slice((this.currentPage - 1) * this.perPage, this.currentPage * this.perPage); },
    get pageSummary() {
        if (!this.rows.length) return 'No entries';
        const first = (this.currentPage - 1) * this.perPage;
        return `Showing ${first + 1} to ${Math.min(first + this.perPage, this.rows.length)} of ${this.rows.length} entries`;
    },
});
/** Copies getters as getters; spreading an object would run them once and freeze the result. */
const mix = (...parts) => parts.reduce((target, part) => Object.defineProperties(target, Object.getOwnPropertyDescriptors(part)), {});

/**
 * Date filter of the full registers, backed by the Livewire page's from/until. The calendar writes the two values
 * one after the other in a single Alpine flush, which would leave tables on the first one, so copy them together.
 */
const dateFilter = enabled => ({
    dates: { from: '', until: '' },
    watchDates() {
        if (!enabled) return;
        this.$watch('[$wire.from, $wire.until]', ([from, until]) => {
            this.dates = { from, until };
            this.page = 1;
        });
    },
});

const dailySeries = (records, days, now) => {
    const buckets = Array.from({ length: days }, (_, index) => {
        const key = formatDate(now - (days - 1 - index) * DAY);
        return { key, label: key.slice(0, 5), attempted: 0, successful: 0 };
    });
    const byDate = Object.fromEntries(buckets.map((item, index) => [item.key, index]));
    records.forEach(item => {
        const bucket = buckets[byDate[formatDate(item.at)]];
        if (!bucket) return;
        bucket.attempted++;
        if (item.duration > 0 || ['Delivered', 'Opened', 'Read'].includes(item.state)) bucket.successful++;
    });
    return buckets;
};
const withHeights = buckets => {
    const max = Math.max(1, ...buckets.map(item => item.attempted));
    return buckets.map(item => ({ ...item, attemptedHeight: item.attempted ? Math.max(3, item.attempted / max * 100) : 1, successfulHeight: item.successful ? Math.max(3, item.successful / max * 100) : 1 }));
};

/** Plain-language settings for the review step and the campaign details dialog. */
const describeConfig = (channel, config) => {
    const ai = [['Voice', config.voice], ['Language', config.language], ['Voice speed', `${config.speed}×`], ['Greeting', config.greeting], ['Conversation script', config.script], ['Payment instructions', config.paymentInstructions]];
    const recording = [['Audio message', config.audio ? `${config.audio.name} (${clock(config.audio.duration)})` : 'Not chosen']];
    return {
        email: () => [['Sender', `${config.senderName} <${config.senderEmail}>`], ['Subject', config.subject], ['Message', config.body]],
        sms: () => [['Sender ID', config.senderId], ['Message', config.body]],
        whatsapp: () => [['Attachment', config.attachment || 'None'], ['Message', config.body]],
        'ai-voice': () => [...ai, ['Calling interval', `${config.interval} seconds`], ['Office number', config.officeNumber]],
        'voice-messaging': () => [...recording, ['Office number', config.officeNumber]],
        'smart-dialer': () => [
            ['Answered calls handled by', boot.channels[config.mode].label], ['Concurrent calls', config.concurrent], ['Calling interval', `${config.interval} seconds`],
            ['Retries', `${config.retries}, every ${config.retryInterval} minutes`], ['Calling hours', `${config.hoursFrom} to ${config.hoursUntil}`],
            ...(config.mode === 'ai-voice' ? ai : recording), ['Office number', config.officeNumber],
        ],
    }[channel]?.() ?? [];
};

window.ccCampaignDetail = () => ({
    get cc() { return this.$store.cc; },
    get campaign() { return this.cc.find(this.cc.campaignView); },
    get settings() { return this.campaign ? describeConfig(this.campaign.channel, this.campaign.config) : []; },
    get tiles() { return this.campaign ? this.cc.metrics(this.campaign.channel, this.cc.tally(this.campaign), this.cc.inFlight(this.campaign).length) : []; },
    get history() { return this.campaign ? [...this.campaign.events].reverse() : []; },
});

window.ccOverview = () => ({
    get cc() { return this.$store.cc; },
    get stats() {
        const campaigns = this.cc.sectionCampaigns;
        const totals = this.cc.tallyAll(campaigns);
        const launched = campaigns.filter(item => item.log.length);
        return [
            { label: 'Total campaigns', value: campaigns.length, hint: boot.section === 'calls' ? 'All call channels and statuses' : 'All message channels and statuses', icon: 'layers' },
            { label: 'Active campaigns', value: campaigns.filter(item => item.status === 'Active').length, hint: 'Running now', icon: 'activity' },
            { label: 'Customers targeted', value: new Set(launched.flatMap(item => item.recipients)).size, hint: 'Unique customers in started campaigns', icon: 'users' },
            { label: 'Successful contacts', value: totals.success, hint: `${percent(totals.success, totals.processed)}% of ${totals.processed} attempts`, icon: 'check' },
            { label: 'Pending campaigns', value: campaigns.filter(item => ['Draft', 'Scheduled'].includes(item.status)).length, hint: 'Draft or scheduled', icon: 'clock' },
            { label: 'Failed contacts', value: totals.processed - totals.success, hint: boot.section === 'calls' ? 'Not answered or not connected' : 'Not delivered', icon: 'info' },
        ];
    },
    get daily() { return withHeights(dailySeries(this.cc.records(this.cc.sectionCampaigns), 14, this.cc.now)); },
    get channelRows() {
        const rows = this.cc.sectionChannels.map(channel => {
            const campaigns = this.cc.ofChannel(channel);
            return { channel, campaigns: campaigns.length, contacts: this.cc.tallyAll(campaigns).processed };
        });
        const max = Math.max(1, ...rows.map(item => item.contacts));
        const total = rows.reduce((sum, item) => sum + item.contacts, 0);
        return rows.map(item => ({ ...item, width: item.contacts / max * 100, share: percent(item.contacts, total) }));
    },
    get recent() { return [...this.cc.sectionCampaigns].sort((a, b) => b.createdAt - a.createdAt).slice(0, 6); },
});

/** Campaign register. A fixed channel limits it to one channel page. */
window.ccCampaignTable = (channel = null) => mix(paging(8), dateFilter(!channel), {
    channel, search: '', filterChannel: '', filterStatus: '', statuses: STATUSES,
    init() {
        this.watchDates();
        const view = queryParam('view');
        if (!channel && this.$store.cc.findInSection(view)) this.$nextTick(() => this.$store.cc.openCampaign(view));
        this.$watch('[search, filterChannel, filterStatus]', () => { this.page = 1; });
    },
    get rows() {
        const search = this.search.trim().toLowerCase();
        const { from, until } = this.dates;
        return this.$store.cc.sectionCampaigns.filter(item => (!this.channel || item.channel === this.channel)
            && (!search || `${item.id} ${item.name} ${item.assignment}`.toLowerCase().includes(search))
            && (!this.filterChannel || item.channel === this.filterChannel)
            && (!this.filterStatus || item.status === this.filterStatus)
            && inRange(item.scheduleAt, from, until)).sort((first, second) => second.id.localeCompare(first.id));
    },
    get filterCount() { return [this.filterChannel, this.filterStatus, this.dates.from || this.dates.until].filter(Boolean).length; },
    clearFilters() {
        this.search = this.filterChannel = this.filterStatus = '';
        if (!channel) this.$wire.from = this.$wire.until = '';
        this.page = 1;
    },
});

/** One form for all six channels: a step-by-step wizard, or a single page on a channel's own screen. */
window.ccCampaignForm = ({ channel = '', wizard = false } = {}) => mix(paging(8), {
    wizard, step: 1, errors: {}, testAddress: '', previewIndex: 0,
    steps: ['Campaign information', 'Communication channel', 'Select customers', 'Configure communication', 'Schedule', 'Review and confirm'],
    search: '', filterOverdue: '', filterState: '', eligibleOnly: false,
    form: null, templates: TEMPLATES, scripts: AI_SCRIPTS, voices: VOICES, languages: LANGUAGES, placeholders: PLACEHOLDERS,

    init() {
        this.form = this.blank(channel);
        if (this.wizard) this.prefill();
        this.$watch('[search, filterOverdue, filterState, eligibleOnly]', () => { this.page = 1; });
    },
    get cc() { return this.$store.cc; },
    blank(selected) {
        return {
            id: null, name: '', description: '', channel: selected, assignment: '', recipients: [], when: 'now', scheduleAt: null,
            configs: Object.fromEntries(Object.keys(boot.channels).map(key => [key, defaultConfig(key)])),
        };
    },
    prefill() {
        const requested = queryParam('channel');
        if (this.cc.sectionChannels.includes(requested)) this.form.channel = requested;
        const campaign = this.cc.findInSection(queryParam('edit'));
        if (!campaign) return;
        if (!this.cc.can('edit', campaign)) {
            this.cc.toast('Only draft and scheduled campaigns can be edited.', 'warning');
            return;
        }
        const copy = JSON.parse(JSON.stringify(campaign));
        Object.assign(this.form, { id: copy.id, name: copy.name, description: copy.description, channel: copy.channel, assignment: copy.assignment, recipients: copy.recipients, when: copy.scheduleAt ? 'later' : 'now' });
        this.form.configs[copy.channel] = copy.config;
        if (copy.scheduleAt) this.$wire.scheduleAt = localIso(copy.scheduleAt);
    },
    get config() { return this.form.configs[this.form.channel] ?? {}; },

    // Channel and customers.
    chooseChannel(value) {
        this.form.channel = value;
        delete this.errors.channel;
        const before = this.form.recipients.length;
        this.form.recipients = this.form.recipients.filter(id => !ineligibility(this.cc.customerById[id], value));
        const removed = before - this.form.recipients.length;
        if (removed) this.cc.toast(`${removed} selected customers cannot be reached by ${this.cc.channelLabel(value)} and were removed.`, 'warning');
    },
    chooseAssignment(id) {
        this.form.assignment = id;
        this.form.recipients = [];
        this.filterState = '';
        this.page = 1;
        delete this.errors.recipients;
    },
    get assignmentCustomers() { return this.cc.customers.filter(item => item.assignment === this.form.assignment); },
    get states() { return [...new Set(this.assignmentCustomers.map(item => item.state))].sort(); },
    get eligible() { return this.assignmentCustomers.filter(item => !ineligibility(item, this.form.channel)); },
    get rows() {
        const search = this.search.trim().toLowerCase();
        const digits = search.replace(/\D/g, '');
        const [min, max] = { 30: [0, 30], 90: [31, 90], 91: [91, Infinity] }[this.filterOverdue] ?? [0, Infinity];
        return this.assignmentCustomers.filter(item => (!search || `${item.name} ${item.id}`.toLowerCase().includes(search) || (digits.length > 2 && item.phone.replace('-', '').includes(digits)))
            && item.daysOverdue >= min && item.daysOverdue <= max
            && (!this.filterState || item.state === this.filterState)
            && (!this.eligibleOnly || !ineligibility(item, this.form.channel)));
    },
    get matchingEligible() { return this.rows.filter(item => !ineligibility(item, this.form.channel)); },
    get allMatchingSelected() {
        const chosen = new Set(this.form.recipients);
        return this.matchingEligible.length > 0 && this.matchingEligible.every(item => chosen.has(item.id));
    },
    toggleAll() {
        const matching = this.matchingEligible.map(item => item.id);
        this.form.recipients = this.allMatchingSelected ? this.form.recipients.filter(id => !matching.includes(id)) : [...new Set([...this.form.recipients, ...matching])];
        delete this.errors.recipients;
    },
    get selectedOutstanding() { return this.form.recipients.reduce((sum, id) => sum + this.cc.customerById[id].outstanding, 0); },

    // Message editing and preview.
    get previewCustomers() { return this.form.recipients.length ? this.form.recipients : ['CUS-2026-001']; },
    get previewCustomer() { return this.cc.customerById[this.previewCustomers[this.previewIndex % this.previewCustomers.length]]; },
    stepPreview(step) { this.previewIndex = (this.previewIndex + step + this.previewCustomers.length) % this.previewCustomers.length; },
    fill(text) { return fillPlaceholders(text, this.previewCustomer, this.config.officeNumber ?? '03-1234 5678'); },
    /** Escapes the text first, then adds the few formats the editors offer. */
    rich(text) {
        const safe = this.fill(text).replace(/[&<>"']/g, character => `&#${character.charCodeAt(0)};`);
        const bold = this.form.channel === 'whatsapp' ? /\*([^*\n]+)\*/g : /\*\*([^*\n]+)\*\*/g;
        return safe.replace(bold, '<strong>$1</strong>').replace(/(^|\s)_([^_\n]+)_(?=\s|$|[.,!?])/g, '$1<em>$2</em>').replace(/^- (.+)$/gm, '•&nbsp; $1');
    },
    applyTemplate(id) {
        const template = this.templates[this.form.channel].find(item => item.id === id);
        this.config.templateId = id;
        this.config.body = template.body;
        if (template.subject) this.config.subject = template.subject;
        this.cc.toast(`Template "${template.name}" applied.`);
    },
    applyScript(id) {
        this.config.scriptId = id;
        this.config.script = this.scripts.find(item => item.id === id).body;
    },
    /** Inserts text at the cursor, or wraps the selection when an ending is given. */
    insert(field, before, after = '') {
        const input = document.getElementById(`cc-${field}`);
        const { selectionStart: start, selectionEnd: end } = input;
        const text = this.config[field] ?? '';
        const middle = text.slice(start, end);
        this.config[field] = text.slice(0, start) + before + middle + after + text.slice(end);
        this.$nextTick(() => {
            input.focus();
            const cursor = start + before.length + middle.length;
            input.setSelectionRange(cursor, cursor);
        });
    },
    placeholder(name) { return `{{${name}}}`; },
    get smsInfo() {
        const text = this.fill(this.config.body);
        const unicode = /[^\n\r !-~£¥èéùìòÇØøÅåΔΦΓΛΩΠΨΣΘΞÆæßÉ¤¡ÄÖÑÜ§¿äöñüà€]/.test(text) || text.includes('`');
        const extended = unicode ? 0 : (text.match(/[\^{}\\[\]~|€]/g) ?? []).length;
        const length = text.length + extended;
        const [single, multi] = unicode ? [70, 67] : [160, 153];
        const segments = length <= single ? 1 : Math.ceil(length / multi);
        return { length, unicode, segments, capacity: segments === 1 ? single : segments * multi, total: segments * this.form.recipients.length };
    },
    sendTest() {
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.testAddress)) {
            this.errors.test = 'Enter a valid email address.';
            return;
        }
        delete this.errors.test;
        this.cc.toast(`Simulated test email to ${this.testAddress}. Nothing was sent.`);
    },
    get emailLimit() {
        const used = this.cc.emailsToday;
        const planned = this.form.recipients.length;
        return { limit: DAILY_EMAIL_LIMIT, used, planned, usedWidth: Math.min(100, used / DAILY_EMAIL_LIMIT * 100), plannedWidth: Math.min(100 - used / DAILY_EMAIL_LIMIT * 100, planned / DAILY_EMAIL_LIMIT * 100), left: Math.max(0, DAILY_EMAIL_LIMIT - used - planned) };
    },
    get usesAi() { return this.form.channel === 'ai-voice' || (this.form.channel === 'smart-dialer' && this.config.mode === 'ai-voice'); },
    get usesRecording() { return this.form.channel === 'voice-messaging' || (this.form.channel === 'smart-dialer' && this.config.mode === 'voice-messaging'); },

    get settings() { return this.form.channel ? describeConfig(this.form.channel, this.config) : []; },

    // Validation and saving.
    check(step) {
        const found = {};
        const { form, config } = this;
        if (step === 1 && !form.name.trim()) found.name = 'Enter a campaign name.';
        if (step === 2 && !form.channel) found.channel = 'Choose a communication channel.';
        if (step === 3) {
            if (!form.assignment) found.assignment = 'Choose an assignment.';
            else if (!form.recipients.length) found.recipients = 'Select at least one customer.';
        }
        if (step === 4) {
            if (form.channel === 'email' && !config.subject?.trim()) found.subject = 'Enter an email subject.';
            if (form.channel === 'email' && !config.senderName?.trim()) found.senderName = 'Enter a sender name.';
            if (!isVoice(form.channel) && !config.body?.trim()) found.body = 'Write a message.';
            if (this.usesAi && !config.greeting?.trim()) found.greeting = 'Enter a greeting message.';
            if (this.usesAi && !config.script?.trim()) found.script = 'Enter a conversation script.';
            if (this.usesRecording && !config.audio) found.audio = 'Upload, record or choose an audio message.';
            if (isVoice(form.channel) && !config.officeNumber?.trim()) found.officeNumber = 'Enter the office contact number.';
            if (form.channel === 'smart-dialer' && config.hoursFrom >= config.hoursUntil) found.hours = 'The end of calling hours must be after the start.';
        }
        if (step === 5 && form.when === 'later') {
            if (!this.$wire.scheduleAt) found.schedule = 'Choose a date and time.';
            else if (new Date(this.$wire.scheduleAt).getTime() <= Date.now()) found.schedule = 'Choose a date and time in the future.';
        }
        return found;
    },
    validate(steps) {
        this.errors = Object.assign({}, ...steps.map(step => this.check(step)));
        const messages = Object.values(this.errors);
        if (messages.length) this.cc.toast(messages.length === 1 ? messages[0] : `${messages.length} fields need attention.`, 'warning');
        return !messages.length;
    },
    next() {
        if (!this.validate([this.step])) return;
        this.go(this.step + 1);
    },
    go(step) {
        this.step = step;
        this.$nextTick(() => {
            this.$refs.stepHeading?.focus({ preventScroll: true });
            window.scrollTo({ top: 0 });
        });
    },
    saveDraft() {
        if (!this.validate(this.wizard ? [1, 2] : [1])) return;
        this.form.scheduleAt = this.form.when === 'later' && this.$wire.scheduleAt ? new Date(this.$wire.scheduleAt).getTime() : null;
        this.finish(this.cc.save(this.form, 'Draft'), 'saved as a draft');
    },
    launch() {
        const valid = this.validate([1, 2, 3, 4, 5]);
        if (!valid) {
            if (this.wizard) this.step = [1, 2, 3, 4, 5].find(step => Object.keys(this.check(step)).length) ?? this.step;
            return;
        }
        const later = this.form.when === 'later';
        this.cc.ask({
            title: later ? 'Schedule this campaign?' : 'Launch this campaign?', confirmLabel: later ? 'Schedule campaign' : 'Launch campaign',
            message: `${this.form.name.trim()} will contact ${this.form.recipients.length} mock customers by ${this.cc.channelLabel(this.form.channel)}. This is a simulation: nothing is really sent or dialled.`,
            run: () => {
                this.form.scheduleAt = later ? new Date(this.$wire.scheduleAt).getTime() : null;
                this.finish(this.cc.save(this.form, later ? 'Scheduled' : 'Active'), later ? 'scheduled' : 'launched');
            },
        });
    },
    finish(campaign, verb) {
        const message = `${campaign.name} ${verb}.`;
        if (this.wizard) {
            this.cc.persist(message);
            location.assign(`${boot.urls.campaigns}?view=${campaign.id}`);
            return;
        }
        this.cc.toast(message);
        this.form = this.blank(this.form.channel);
        this.$wire.scheduleAt = '';
        this.errors = {};
        this.$dispatch('cc-campaign-saved', { id: campaign.id });
    },
});

/** Results and controls for one campaign, or totals for the whole channel. */
window.ccMonitor = channel => ({
    channel, selected: 'all',
    init() {
        const requested = this.$store.cc.find(queryParam('campaign'));
        const active = this.$store.cc.ofChannel(channel).find(item => item.status === 'Active');
        this.selected = (requested?.channel === channel ? requested : active)?.id ?? 'all';
        this.$watch('selected', () => this.focus());
        this.focus();
    },
    focus() { this.$store.cc.focus = this.selected === 'all' ? null : this.selected; },
    get campaign() { return this.selected === 'all' ? null : this.$store.cc.find(this.selected); },
    get scope() { return this.campaign ? [this.campaign] : this.$store.cc.ofChannel(channel); },
    get result() { return this.$store.cc.tallyAll(this.scope); },
    get inFlight() { return this.scope.flatMap(item => this.$store.cc.inFlight(item)); },
    get tiles() { return this.$store.cc.metrics(channel, this.result, this.inFlight.length); },
    get progress() { return Math.round(percent(this.result.processed, this.result.total)); },
    get activityRows() {
        const mode = this.campaign && isVoice(channel) ? boot.channels[handlingMode(this.campaign)].label : '';
        const live = this.campaign ? this.inFlight.map(item => ({ ...item, modeLabel: mode, outcome: 'In progress' })) : [];
        return [...live, ...this.$store.cc.records(this.scope).slice(0, 10)];
    },
});

window.ccCallTable = (channel = '') => mix(paging(channel ? 8 : 10), dateFilter(!channel), {
    search: '', filterCampaign: '', filterType: channel, filterStatus: '', filterOutcome: '',
    callStatuses: CALL_STATUSES, callOutcomes: CALL_OUTCOMES,
    init() {
        this.watchDates();
        this.$watch('[search, filterCampaign, filterType, filterStatus, filterOutcome]', () => { this.page = 1; });
    },
    get campaigns() { return this.$store.cc.campaigns.filter(item => isVoice(item.channel) && item.log.length && (!this.filterType || item.channel === this.filterType)); },
    get rows() {
        const search = this.search.trim().toLowerCase();
        const { from, until } = this.dates;
        return this.$store.cc.calls.filter(item => (!search || `${item.customer.name} ${item.customer.id} ${item.customer.phone} ${item.id}`.toLowerCase().includes(search))
            && (!this.filterCampaign || item.campaignId === this.filterCampaign)
            && (!this.filterType || item.channel === this.filterType)
            && (!this.filterStatus || item.state === this.filterStatus)
            && (!this.filterOutcome || item.outcome === this.filterOutcome)
            && inRange(item.at, from, until));
    },
    get filterCount() { return [this.filterCampaign, this.filterType, this.filterStatus, this.filterOutcome, this.dates.from || this.dates.until].filter(Boolean).length; },
    clearFilters() {
        this.search = this.filterCampaign = this.filterStatus = this.filterOutcome = '';
        this.filterType = channel;
        if (!channel) this.$wire.from = this.$wire.until = '';
        this.page = 1;
    },
});

window.ccReports = () => ({
    period: 'all',
    get cc() { return this.$store.cc; },
    get campaigns() {
        if (this.period === 'all') return this.cc.sectionCampaigns;
        const start = this.cc.now - Number(this.period) * DAY;
        return this.cc.sectionCampaigns.filter(item => (item.scheduleAt ?? item.createdAt) >= start);
    },
    get started() { return this.campaigns.filter(item => item.log.length); },
    get totals() { return this.cc.tallyAll(this.campaigns); },
    get stats() {
        const completed = this.started.filter(item => item.status === 'Completed').length;
        const contacted = new Set(this.started.flatMap(item => item.recipients.slice(0, item.log.length)));
        return [
            { label: 'Total campaigns', value: this.campaigns.length, hint: `${this.started.length} started`, icon: 'layers' },
            { label: 'Customers contacted', value: contacted.size, hint: `${this.totals.processed} contact attempts`, icon: 'users' },
            { label: 'Successful contact rate', value: `${percent(this.totals.success, this.totals.processed)}%`, hint: `${this.totals.success} ${boot.section === 'calls' ? 'answered' : 'delivered'}`, icon: 'check' },
            { label: 'Campaign completion rate', value: `${percent(completed, this.started.length)}%`, hint: `${completed} of ${this.started.length} started campaigns`, icon: 'chart' },
        ];
    },
    get daily() { return withHeights(dailySeries(this.cc.records(this.campaigns), this.period === '7' ? 7 : 14, this.cc.now)); },
    get campaignRows() { return this.started.map(item => ({ campaign: item, result: this.cc.tally(item) })).map(row => ({ ...row, rate: percent(row.result.success, row.result.processed) })).sort((a, b) => b.rate - a.rate); },
    get channelRows() {
        return this.cc.sectionChannels.map(channel => {
            const campaigns = this.campaigns.filter(item => item.channel === channel);
            const result = this.cc.tallyAll(campaigns);
            return { channel, campaigns: campaigns.length, result, rate: percent(result.success, result.processed), tiles: this.cc.metrics(channel, result, campaigns.flatMap(item => this.cc.inFlight(item)).length) };
        });
    },
    /** Call outcomes, or the latest status of each message. */
    get outcomes() {
        const records = this.cc.records(this.campaigns);
        const [labels, field] = boot.section === 'calls' ? [CALL_OUTCOMES, 'outcome'] : [['Delivered', 'Opened', 'Read', 'Failed'], 'state'];
        const counts = labels.map(label => ({ label, value: records.filter(item => item[field] === label).length })).filter(item => item.value).sort((a, b) => b.value - a.value);
        const max = Math.max(1, ...counts.map(item => item.value));
        return counts.map(item => ({ ...item, width: item.value / max * 100, share: percent(item.value, records.length) }));
    },
});

/** Audio preview. Uploaded files play from this browser; every other clip is a silent simulation. */
window.ccPlayer = source => ({
    playing: false, position: 0, timer: null, element: null, key: null,
    init() {
        this.$watch('clip.key', () => this.load());
        this.load();
    },
    destroy() { this.stop(); },
    get clip() { return source() ?? { key: '', duration: 0, url: null }; },
    get bars() { return Array.from({ length: 56 }, (_, index) => 18 + Math.round(chance(`${this.clip.key}:${index}`) * 82)); },
    get share() { return this.clip.duration ? this.position / this.clip.duration : 0; },
    load() {
        this.stop();
        this.position = 0;
        this.element = this.clip.url ? new Audio(this.clip.url) : null;
    },
    toggle() { this.playing ? this.stop() : this.play(); },
    play() {
        if (!this.clip.duration) return;
        if (this.position >= this.clip.duration) this.position = 0;
        this.playing = true;
        if (this.element) {
            this.element.currentTime = this.position;
            this.element.play().catch(() => this.stop());
        }
        let last = performance.now();
        this.timer = setInterval(() => {
            const now = performance.now();
            this.position = this.element ? this.element.currentTime : this.position + (now - last) / 1000;
            last = now;
            if (this.position >= this.clip.duration || this.element?.ended) {
                this.stop();
                this.position = this.clip.duration;
            }
        }, 100);
    },
    stop() {
        clearInterval(this.timer);
        this.element?.pause();
        this.playing = false;
    },
    seek(value) {
        this.position = Number(value);
        if (this.element) this.element.currentTime = this.position;
    },
});

/** Upload, simulated recording and the sample library. Works on the campaign form around it. */
window.ccAudioSource = () => ({
    recording: false, seconds: 0, timer: null, audioError: '',
    get audio() { return this.config.audio; },
    get clip() { return this.audio ? { key: `${this.audio.name}:${this.audio.duration}`, duration: this.audio.duration, url: this.audio.url } : null; },
    use(audio) {
        if (this.audio?.url) URL.revokeObjectURL(this.audio.url);
        this.config.audio = audio;
        this.audioError = '';
        delete this.errors.audio;
    },
    useSample() { this.use({ ...SAMPLE_AUDIO }); },
    upload(event) {
        const file = event.target.files[0];
        event.target.value = '';
        if (!file) return;
        if (!file.type.startsWith('audio/') || file.size > 10 * 1024 * 1024) {
            this.audioError = 'Choose an audio file (MP3, WAV or M4A) up to 10 MB.';
            return;
        }
        const url = URL.createObjectURL(file);
        const probe = new Audio(url);
        probe.addEventListener('loadedmetadata', () => this.use({ name: file.name, duration: Math.max(1, Math.round(Number.isFinite(probe.duration) ? probe.duration : 30)), source: 'upload', url }), { once: true });
        probe.addEventListener('error', () => {
            URL.revokeObjectURL(url);
            this.audioError = 'This file could not be read as audio.';
        }, { once: true });
    },
    startRecording() {
        this.recording = true;
        this.seconds = 0;
        this.timer = setInterval(() => { this.seconds++; if (this.seconds >= 120) this.stopRecording(); }, 1000);
    },
    stopRecording() {
        clearInterval(this.timer);
        this.recording = false;
        this.use({ name: `recording-${localIso(Date.now()).slice(0, 16).replace(/[T:]/g, '-')}.wav`, duration: Math.max(1, this.seconds), source: 'recording', url: null });
        this.$store.cc.toast('Simulated recording saved. The microphone was not used.');
    },
    remove() {
        this.$store.cc.ask({ title: 'Remove this audio?', message: 'You will need to upload, record or choose another message before launching.', tone: 'danger', confirmLabel: 'Remove audio', run: () => this.use(null) });
    },
    destroy() { clearInterval(this.timer); },
});

/** Plays the AI conversation one message at a time. Works on the campaign form around it. */
window.ccConversation = () => ({
    scenarios: SCENARIOS, scenario: 'promise', shown: 0, timer: null,
    get lines() { return conversation(this.scenario, this.previewCustomer, this.config); },
    get visible() { return this.lines.slice(0, this.shown); },
    get finished() { return this.shown >= this.lines.length; },
    get upcoming() { return this.timer && !this.finished ? this.lines[this.shown].who : null; },
    choose(scenario) { this.scenario = scenario; this.play(); },
    play() {
        clearInterval(this.timer);
        this.shown = 0;
        this.timer = setInterval(() => {
            this.shown++;
            if (this.shown >= this.lines.length) { clearInterval(this.timer); this.timer = null; }
            this.$nextTick(() => { this.$refs.thread.scrollTop = this.$refs.thread.scrollHeight; });
        }, 1100);
    },
    destroy() { clearInterval(this.timer); },
});

window.ccCallDetail = () => ({
    get call() { return this.$store.cc.callView; },
    get campaign() { return this.call && this.$store.cc.find(this.call.campaignId); },
    get clip() { return this.call ? { key: this.call.id, duration: this.call.duration, url: null } : null; },
    get lines() { return this.call && this.campaign ? transcriptOf(this.call, this.campaign) : []; },
    get nextAction() { return Object.values(SCENARIOS).find(item => item.outcome === this.call?.outcome)?.next ?? ''; },
});
