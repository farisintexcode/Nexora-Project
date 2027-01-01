// Turns a campaign into results, call records and conversations. Every page reads its numbers from here.
import { boot, chance } from './data';

const CONNECTED = ['Completed', 'Answered'];
const SUCCESSFUL = [...CONNECTED, 'Delivered', 'Opened', 'Read'];

export const isVoice = channel => boot.channels[channel]?.voice ?? false;
/** AI conversation or recorded message: the dialler hands answered calls to one of the two. */
export const handlingMode = campaign => campaign.channel === 'smart-dialer' ? campaign.config.mode : campaign.channel;

export const money = amount => amount.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const pad = value => String(value).padStart(2, '0');
export const formatDate = value => {
    if (!value) return '';
    const date = new Date(value);
    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
};
export const formatTime = value => {
    const date = new Date(value);
    return `${pad(date.getHours())}:${pad(date.getMinutes())}`;
};
export const formatDateTime = value => value ? `${formatDate(value)}, ${formatTime(value)}` : '';
export const clock = seconds => `${Math.floor(seconds / 60)}:${pad(Math.floor(seconds % 60))}`;

export const fillPlaceholders = (text, customer, officeNumber) => {
    const values = {
        customer_name: customer.name, customer_reference: customer.id, outstanding_amount: money(customer.outstanding),
        due_date: formatDate(customer.dueDate), assignment_id: customer.assignment, office_number: officeNumber,
    };
    return (text ?? '').replace(/\{\{\s*(\w+)\s*\}\}/g, (match, key) => values[key] ?? match);
};

export const SCENARIOS = {
    promise: { label: 'Customer promises to pay', outcome: 'Promise to Pay', tone: 'success', next: 'Payment reminder is set for the promised date.' },
    information: { label: 'Customer requests information', outcome: 'Information Requested', tone: 'info', next: 'Send the account statement to the customer.' },
    dispute: { label: 'Customer disputes the amount', outcome: 'Amount Disputed', tone: 'danger', next: 'Admin reviews the account before any further contact.' },
    unavailable: { label: 'Customer is unavailable', outcome: 'Customer Unavailable', tone: 'neutral', next: 'Call again at a different time of day.' },
    callback: { label: 'Customer requests a callback', outcome: 'Callback Requested', tone: 'warning', next: 'Callback is added for the requested time.' },
};
export const CALL_OUTCOMES = [...Object.values(SCENARIOS).map(item => item.outcome), 'Call Disconnected', 'Message Played', 'Message Partly Played', 'No Answer', 'Line Busy', 'Number Unreachable'];

const pickScenario = value => value < 0.42 ? 'promise' : value < 0.6 ? 'information' : value < 0.78 ? 'callback' : value < 0.88 ? 'dispute' : 'unavailable';

/** The simulated result of contacting one customer; it depends only on the campaign and customer. */
export const contactResult = (campaign, customerId) => {
    const value = chance(`${campaign.id}:${customerId}`);
    if (campaign.channel === 'email') return { state: value < 0.04 ? 'Failed' : value < 0.52 ? 'Opened' : 'Delivered' };
    if (campaign.channel === 'sms') return { state: value < 0.05 ? 'Failed' : 'Delivered' };
    if (campaign.channel === 'whatsapp') return { state: value < 0.05 ? 'Failed' : value < 0.7 ? 'Read' : 'Delivered' };

    const detail = chance(`${customerId}:${campaign.id}:detail`);
    const mode = handlingMode(campaign);
    if (value >= 0.94) return { state: 'Failed', outcome: 'Number Unreachable', duration: 0 };
    if (value >= 0.86) return { state: 'Busy', outcome: 'Line Busy', duration: 0 };
    if (value >= 0.66) return { state: 'No Answer', outcome: 'No Answer', duration: 0 };
    const early = value >= 0.58;
    if (mode === 'voice-messaging') {
        const length = campaign.config.audio?.duration ?? 30;
        return early ? { state: 'Answered', outcome: 'Message Partly Played', duration: Math.max(3, Math.round(length * (0.2 + detail * 0.5))) } : { state: 'Completed', outcome: 'Message Played', duration: length + 2 };
    }
    if (early) return { state: 'Answered', outcome: 'Call Disconnected', duration: 6 + Math.round(detail * 12) };
    const scenario = pickScenario(detail);
    const base = scenario === 'unavailable' ? 22 : 55;
    return { state: 'Completed', scenario, outcome: SCENARIOS[scenario].outcome, duration: base + Math.round(chance(`${customerId}${campaign.id}length`) * base) };
};

const cache = new Map();
const remember = (kind, campaign, build) => {
    const signature = `${campaign.log.length}/${campaign.recipients.length}/${campaign.name}/${campaign.status}`;
    const key = `${kind}:${campaign.id}`;
    const hit = cache.get(key);
    if (hit?.signature === signature) return hit.value;
    const value = build();
    cache.set(key, { signature, value });
    return value;
};

const EMPTY_TALLY = { total: 0, processed: 0, delivered: 0, seen: 0, answered: 0, completed: 0, noAnswer: 0, busy: 0, failed: 0, success: 0 };

export const tally = campaign => remember('tally', campaign, () => {
    const result = { ...EMPTY_TALLY, total: campaign.recipients.length, processed: campaign.log.length };
    campaign.recipients.slice(0, campaign.log.length).forEach(customerId => {
        const { state } = contactResult(campaign, customerId);
        if (SUCCESSFUL.includes(state)) result.success++;
        if (['Delivered', 'Opened', 'Read'].includes(state)) result.delivered++;
        if (['Opened', 'Read'].includes(state)) result.seen++;
        if (CONNECTED.includes(state)) result.answered++;
        if (state === 'Completed') result.completed++;
        if (state === 'No Answer') result.noAnswer++;
        if (state === 'Busy') result.busy++;
        if (state === 'Failed') result.failed++;
    });
    return result;
});

export const tallyAll = campaigns => campaigns.map(tally).reduce((sum, item) => {
    Object.keys(sum).forEach(key => { sum[key] += item[key]; });
    return sum;
}, { ...EMPTY_TALLY });

export const percent = (part, whole) => whole ? Math.round(part / whole * 1000) / 10 : 0;

/** Result tiles for a channel, in the order the client expects to read them. */
export const metrics = (channel, result, inProgress = 0) => {
    const share = (value, of = result.processed) => `${percent(value, of)}%`;
    const sent = { label: channel === 'whatsapp' ? 'Messages sent' : 'Sent', value: result.processed, hint: `${share(result.processed, result.total)} of total` };
    const delivered = { label: 'Delivered', value: result.delivered, hint: `${share(result.delivered)} of sent` };
    const failed = { label: 'Failed', value: result.failed, hint: `${share(result.failed)} of ${isVoice(channel) ? 'calls' : 'sent'}` };
    if (channel === 'email') return [{ label: 'Total emails', value: result.total }, sent, delivered, { label: 'Opened', value: result.seen, hint: `${share(result.seen)} of sent` }, failed];
    if (channel === 'sms') return [{ label: 'Total SMS', value: result.total }, sent, delivered, failed];
    if (channel === 'whatsapp') return [{ label: 'Total recipients', value: result.total }, sent, delivered, { label: 'Read', value: result.seen, hint: `${share(result.seen)} of sent` }, failed];

    const answered = { label: 'Answered', value: result.answered, hint: `${share(result.answered)} of calls` };
    const completed = { label: 'Completed', value: result.completed, hint: 'Answered and finished' };
    const noAnswer = { label: 'No answer', value: result.noAnswer, hint: `${share(result.noAnswer)} of calls` };
    const busy = { label: 'Busy', value: result.busy, hint: `${share(result.busy)} of calls` };
    if (channel === 'ai-voice') return [{ label: 'Total numbers', value: result.total }, { label: 'Calls initiated', value: result.processed, hint: `${share(result.processed, result.total)} of total` }, answered, completed, noAnswer, busy, failed];
    if (channel === 'voice-messaging') return [{ label: 'Total calls', value: result.total }, answered, completed, noAnswer, busy, failed];
    return [
        { label: 'Total numbers', value: result.total }, { label: 'Numbers dialled', value: result.processed + inProgress },
        { label: 'Calls in progress', value: inProgress }, answered, noAnswer, busy, failed,
        { label: 'Remaining numbers', value: result.total - result.processed - inProgress }, { label: 'Campaign progress', value: `${Math.round(percent(result.processed, result.total))}%` },
    ];
};

/** One row per contact already made, newest first. */
export const contactRecords = (campaign, customerById) => remember('records', campaign, () => campaign.log.map((at, position) => {
    const customer = customerById[campaign.recipients[position]];
    const mode = handlingMode(campaign);
    return {
        id: `${isVoice(campaign.channel) ? 'CALL' : 'MSG'}-${campaign.id.slice(-4)}-${String(position + 1).padStart(3, '0')}`,
        campaignId: campaign.id, campaignName: campaign.name, channel: campaign.channel, type: boot.channels[campaign.channel].label,
        mode, modeLabel: boot.channels[mode].label, customer, at, ...contactResult(campaign, customer.id),
    };
}).reverse());

const upcomingFriday = from => {
    const date = new Date(from);
    date.setDate(date.getDate() + ((5 - date.getDay() + 7) % 7 || 7));
    return formatDate(date);
};

/** The two-way conversation for a scenario, written with the campaign's own greeting and script. */
export const conversation = (scenario, customer, config, at = Date.now()) => {
    const fill = text => fillPlaceholders(text, customer, config.officeNumber);
    const ai = text => ({ who: 'ai', text: fill(text) });
    const person = text => ({ who: 'customer', text });
    const promisedDate = upcomingFriday(at);
    if (scenario === 'unavailable') {
        return [ai(config.greeting), person('No, sorry. They are not at home at the moment.'), ai('Thank you for letting me know. We will call again another time. Goodbye.')];
    }
    const opening = [ai(config.greeting), person('Yes, speaking.'), ai(config.script)];
    const replies = {
        promise: [person('My salary comes in this week. I can pay the full amount by Friday.'), ai(`Thank you. I have noted your promise to pay RM{{outstanding_amount}} by ${promisedDate}. {{payment}}`.replace('{{payment}}', config.paymentInstructions)), person('Okay, noted.'), ai('Thank you for your time, {{customer_name}}. Goodbye.')],
        information: [person('Can you tell me what this amount is for? I need more details first.'), ai('Of course. The balance of RM{{outstanding_amount}} is for account {{customer_reference}} and was due on {{due_date}}. Our office will send you a full statement.'), person('Yes, please send it to my email.'), ai('It has been requested. You can also call us at {{office_number}}. Goodbye.')],
        dispute: [person('That amount is not correct. I already made a payment last month.'), ai('I understand, and I am sorry for the inconvenience. I will record this as a dispute so that our office can check your account.'), person('Please check. I have the receipt.'), ai('Thank you. Please keep the receipt ready. Our office will contact you, or you can call {{office_number}}. Goodbye.')],
        callback: [person('I am driving now. Can you call me back tomorrow afternoon?'), ai('Certainly. Is 3:00 in the afternoon suitable for you?'), person('Yes, 3 o\'clock is fine.'), ai('Thank you. We will call you back tomorrow at 3:00 PM. Goodbye.')],
    };
    return [...opening, ...replies[scenario]];
};

export const transcriptOf = (record, campaign) => {
    if (!record.duration) return [];
    if (record.mode === 'voice-messaging') {
        const audio = campaign.config.audio;
        if (audio?.source !== 'library') return [{ who: 'recording', text: `Recorded message "${audio?.name}" was played. No transcript is available for uploaded audio in this prototype.` }];
        return [{ who: 'recording', text: `This is a payment reminder from Nexora Collections. Our records show that your account has an overdue balance. Please arrange payment, or call our office at ${campaign.config.officeNumber} for assistance. Thank you.` }];
    }
    const lines = conversation(record.scenario ?? 'promise', record.customer, campaign.config, record.at);
    return record.scenario ? lines : lines.slice(0, 2);
};
