// Mock data for the Call Centre UI prototype. Nothing here is a real customer, and nothing is sent or dialled.
const bootElement = document.getElementById('call-centre-boot');

/** Channel list, page URLs and the signed-in Admin, rendered by the Blade shell. */
export const boot = JSON.parse(bootElement?.textContent || '{"channels":{},"urls":{},"user":"Admin"}');

export const DAILY_EMAIL_LIMIT = 1000;
export const OFFICE_NUMBER = '03-1234 5678';
export const SAMPLE_AUDIO = { name: 'payment-reminder-en.mp3', duration: 34, source: 'library', url: null };

export const STATUSES = ['Draft', 'Scheduled', 'Active', 'Paused', 'Completed', 'Cancelled', 'Failed'];
export const CALL_STATUSES = ['Completed', 'Answered', 'No Answer', 'Busy', 'Failed'];
export const PLACEHOLDERS = ['customer_name', 'customer_reference', 'outstanding_amount', 'due_date', 'assignment_id', 'office_number'];

/** Repeatable pseudo-random number in [0, 1), so the same campaign always shows the same results. */
export const chance = key => {
    let hash = 2166136261;
    for (let index = 0; index < key.length; index++) {
        hash = Math.imul(hash ^ key.charCodeAt(index), 16777619);
    }
    hash = Math.imul(hash ^ (hash >>> 16), 2246822507);
    hash = Math.imul(hash ^ (hash >>> 13), 3266489909);
    return ((hash ^ (hash >>> 16)) >>> 0) / 4294967296;
};
const pick = (list, key) => list[Math.floor(chance(key) * list.length)];

export const ASSIGNMENTS = [
    { id: 'ASG-26-0001', name: 'Klang Valley Utility Arrears', size: 72, states: ['Selangor', 'Kuala Lumpur'] },
    { id: 'ASG-26-0002', name: 'Selangor Residential Recovery', size: 64, states: ['Selangor'] },
    { id: 'ASG-26-0003', name: 'Penang Service Charge Accounts', size: 58, states: ['Pulau Pinang', 'Kedah'] },
    { id: 'ASG-26-0004', name: 'Johor Commercial Accounts', size: 80, states: ['Johor'] },
    { id: 'ASG-26-0005', name: 'Perak Overdue Balances', size: 46, states: ['Perak'] },
    { id: 'ASG-26-0006', name: 'East Coast Follow-up', size: 60, states: ['Pahang', 'Terengganu', 'Kelantan'] },
];

const MALAY_MEN = ['Ahmad Faiz', 'Muhammad Danish', 'Mohd Rizal', 'Azman', 'Hafiz', 'Syafiq', 'Khairul Anuar', 'Zulkifli', 'Faizal', 'Amirul Hakim', 'Shahrul', 'Nazri'];
const MALAY_WOMEN = ['Nurul Izzah', 'Siti Aminah', 'Farah Nadia', 'Noraini', 'Aisyah', 'Rohana', 'Nur Syafiqah', 'Haslinda', 'Zuraidah', 'Intan Suraya'];
const MALAY_FATHERS = ['Abdullah', 'Ismail', 'Razak', 'Othman', 'Hassan', 'Yusof', 'Ibrahim', 'Mansor', 'Zainal', 'Kamaruddin', 'Salleh', 'Hamzah'];
const CHINESE_SURNAMES = ['Tan', 'Lim', 'Lee', 'Wong', 'Ng', 'Chong', 'Ooi', 'Teoh', 'Chan', 'Goh', 'Yap'];
const CHINESE_GIVEN = ['Wei Ming', 'Siew Ling', 'Kok Leong', 'Mei Yee', 'Jia Hui', 'Chee Keong', 'Pei Shan', 'Boon Huat', 'Yee Ling', 'Zhi Hao', 'Swee Lan'];
const INDIAN_MEN = ['Suresh', 'Ganesan', 'Prakash', 'Vijay', 'Ravi', 'Dinesh', 'Kumaran'];
const INDIAN_WOMEN = ['Kavitha', 'Priya', 'Shanti', 'Malathi', 'Deepa', 'Revathi'];
const INDIAN_FATHERS = ['Subramaniam', 'Krishnan', 'Raman', 'Muthusamy', 'Balakrishnan', 'Arumugam', 'Perumal'];
const PHONE_PREFIXES = ['010', '011', '012', '013', '014', '016', '017', '018', '019'];

const customerName = key => {
    const group = chance(`group${key}`);
    if (group < 0.34) return `${pick(MALAY_MEN, `a${key}`)} bin ${pick(MALAY_FATHERS, `b${key}`)}`;
    if (group < 0.6) return `${pick(MALAY_WOMEN, `a${key}`)} binti ${pick(MALAY_FATHERS, `b${key}`)}`;
    if (group < 0.85) return `${pick(CHINESE_SURNAMES, `a${key}`)} ${pick(CHINESE_GIVEN, `b${key}`)}`;
    if (group < 0.93) return `${pick(INDIAN_MEN, `a${key}`)} a/l ${pick(INDIAN_FATHERS, `b${key}`)}`;
    return `${pick(INDIAN_WOMEN, `a${key}`)} a/p ${pick(INDIAN_FATHERS, `b${key}`)}`;
};

const DAY = 86400000;

/** Builds the same customer list every time; only due dates move with the date the demo data was created. */
export const buildCustomers = anchor => {
    const usedNames = new Set(['Ahmad Hakimi']);
    let number = 0;
    return ASSIGNMENTS.flatMap(assignment => Array.from({ length: assignment.size }, () => {
        number++;
        const key = `customer-${number}`;
        let name = 'Ahmad Hakimi';
        for (let attempt = 0; number > 1 && usedNames.has(name); attempt++) name = customerName(`${key}-${attempt}`);
        usedNames.add(name);
        const prefix = pick(PHONE_PREFIXES, `prefix${key}`);
        const digits = String(Math.floor(chance(`phone${key}`) * 9e7) + 1e7).slice(0, prefix === '011' ? 8 : 7);
        const daysOverdue = number === 1 ? 45 : 12 + Math.floor(chance(`due${key}`) * 200);
        const mailbox = name.toLowerCase().replace(/ (bin|binti|a\/l|a\/p) /, ' ').replace(/[^a-z]+/g, '.');
        return {
            id: `CUS-2026-${String(number).padStart(3, '0')}`,
            name,
            phone: number === 1 ? '012-3456789' : `${prefix}-${digits}`,
            email: number > 1 && chance(`email${key}`) < 0.08 ? null : `${mailbox}@example.com`,
            whatsapp: number === 1 || chance(`whatsapp${key}`) > 0.07,
            optedOut: number > 1 && chance(`optout${key}`) < 0.03,
            outstanding: number === 1 ? 2500 : Math.round((120 + chance(`amount${key}`) ** 2 * 9400) * 20) / 20,
            daysOverdue,
            dueDate: new Date(anchor - daysOverdue * DAY).toISOString(),
            assignment: assignment.id,
            state: number === 1 ? 'Selangor' : pick(assignment.states, `state${key}`),
        };
    }));
};

/** Why a customer cannot be contacted on a channel, or an empty string when they can. */
export const ineligibility = (customer, channel) => {
    if (customer.optedOut) return 'Opted out';
    if (channel === 'email' && !customer.email) return 'No email address';
    if (channel === 'whatsapp' && !customer.whatsapp) return 'Not on WhatsApp';
    return '';
};

export const TEMPLATES = {
    email: [
        { id: 'reminder', name: 'Friendly payment reminder', subject: 'Payment reminder for account {{customer_reference}}', body: 'Dear {{customer_name}},\n\nOur records show an outstanding balance of **RM{{outstanding_amount}}** on your account {{customer_reference}}, which was due on {{due_date}}.\n\nPlease arrange payment at your earliest convenience. If you have already paid, kindly ignore this message.\n\nFor assistance, call our office at {{office_number}}.\n\nThank you,\nNexora Collections' },
        { id: 'overdue', name: 'Overdue notice', subject: 'Overdue notice: RM{{outstanding_amount}} outstanding', body: 'Dear {{customer_name}},\n\nDespite our earlier reminder, **RM{{outstanding_amount}}** remains unpaid on account {{customer_reference}}.\n\nTo settle your account you may:\n- Pay the full amount online\n- Call us to discuss an instalment plan\n\nPlease contact us at {{office_number}} within 7 days.\n\nThank you,\nNexora Collections' },
        { id: 'instalment', name: 'Instalment plan offer', subject: 'An instalment plan for account {{customer_reference}}', body: 'Dear {{customer_name}},\n\nWe understand that paying RM{{outstanding_amount}} at once may be difficult. You may qualify for an **instalment plan of up to 6 months**.\n\nReply to this email or call {{office_number}} to find out more.\n\nThank you,\nNexora Collections' },
    ],
    sms: [
        { id: 'reminder', name: 'Payment reminder', body: 'Nexora: Dear {{customer_name}}, RM{{outstanding_amount}} is outstanding on account {{customer_reference}}. Please pay soon or call {{office_number}}.' },
        { id: 'final', name: 'Final reminder', body: 'Nexora: FINAL REMINDER. Account {{customer_reference}} has RM{{outstanding_amount}} overdue since {{due_date}}. Please call {{office_number}} within 7 days to avoid further action.' },
        { id: 'malay', name: 'Peringatan bayaran (BM)', body: 'Nexora: {{customer_name}}, baki tertunggak akaun {{customer_reference}} ialah RM{{outstanding_amount}}. Sila jelaskan bayaran atau hubungi {{office_number}}.' },
    ],
    whatsapp: [
        { id: 'reminder', name: 'Payment reminder', body: 'Hello {{customer_name}} 👋\n\nThis is a reminder from *Nexora Collections*. Your account {{customer_reference}} has an outstanding balance of *RM{{outstanding_amount}}*, due on {{due_date}}.\n\nReply to this message or call {{office_number}} if you need help.' },
        { id: 'statement', name: 'Statement with attachment', body: 'Hello {{customer_name}},\n\nPlease find your latest statement attached. The outstanding balance is *RM{{outstanding_amount}}*.\n\nThank you.' },
        { id: 'promise', name: 'Promise-to-pay follow-up', body: 'Hello {{customer_name}},\n\nThank you for speaking with us. This is a reminder of your promised payment of *RM{{outstanding_amount}}* for account {{customer_reference}}.\n\nIf you have paid, please share your receipt here.' },
    ],
};

export const AI_SCRIPTS = [
    { id: 'reminder', name: 'Standard payment reminder', body: 'Hello {{customer_name}}, we are calling regarding your outstanding account balance of RM{{outstanding_amount}}. May we know when you expect to make the payment?' },
    { id: 'final', name: 'Overdue follow-up', body: 'Hello {{customer_name}}, your account {{customer_reference}} has been overdue since {{due_date}} with RM{{outstanding_amount}} unpaid. When will you be able to settle this amount?' },
    { id: 'instalment', name: 'Instalment plan offer', body: 'Hello {{customer_name}}, you have RM{{outstanding_amount}} outstanding. We can offer an instalment plan. Would you like to settle in full, or shall we discuss monthly payments?' },
];

export const VOICES = ['Aina (female, warm)', 'Daniel (male, professional)', 'Mei (female, clear)', 'Arjun (male, friendly)'];
export const LANGUAGES = ['English (Malaysia)', 'Bahasa Malaysia', 'Mandarin', 'Tamil'];

export const defaultConfig = channel => {
    const template = TEMPLATES[channel]?.[0];
    const aiVoice = { voice: VOICES[0], language: LANGUAGES[0], speed: 1, greeting: 'Good day. This is the Nexora automated assistant. Am I speaking with {{customer_name}}?', scriptId: 'reminder', script: AI_SCRIPTS[0].body, paymentInstructions: 'You can pay through online banking or at our office, using your customer reference {{customer_reference}}.', officeNumber: OFFICE_NUMBER };
    return {
        email: { senderName: 'Nexora Collections', senderEmail: 'collections@nexora.example', templateId: template?.id, subject: template?.subject, body: template?.body },
        sms: { senderId: 'NEXORA', templateId: template?.id, body: template?.body },
        whatsapp: { templateId: template?.id, body: template?.body, attachment: '' },
        'ai-voice': { ...aiVoice, interval: 30 },
        'voice-messaging': { audio: { ...SAMPLE_AUDIO }, officeNumber: OFFICE_NUMBER },
        'smart-dialer': { ...aiVoice, mode: 'ai-voice', audio: { ...SAMPLE_AUDIO }, concurrent: 5, interval: 10, retries: 2, retryInterval: 30, hoursFrom: '09:00', hoursUntil: '18:00' },
    }[channel];
};

// name, description, channel, assignment, recipients, status, day offset, start time, created by, share processed, dialer mode
const SEEDS = [
    ['October Arrears Email Notice', 'First email notice for balances older than 30 days.', 'email', 0, 64, 'Completed', -26, '09:30', 'Nur Aisyah', 1],
    ['Selangor SMS Payment Reminder', 'Short SMS reminder before the first call attempt.', 'sms', 1, 60, 'Completed', -24, '10:00', 'Faizal Rahman', 1],
    ['Penang WhatsApp Statement', 'Statement of account shared on WhatsApp.', 'whatsapp', 2, 50, 'Completed', -21, '11:00', 'Nur Aisyah', 1],
    ['Johor Commercial AI Reminder', 'AI Voice Assistant reminder for commercial accounts.', 'ai-voice', 3, 58, 'Completed', -19, '09:30', 'Faizal Rahman', 1],
    ['Perak Recorded Reminder', 'Pre-recorded voice reminder in English.', 'voice-messaging', 4, 42, 'Completed', -17, '10:30', 'Nur Aisyah', 1],
    ['Klang Valley Dialer Wave 1', 'First outbound dialler wave handled by the AI Voice Assistant.', 'smart-dialer', 0, 66, 'Completed', -15, '09:15', 'Faizal Rahman', 1, 'ai-voice'],
    ['East Coast Email Follow-up', 'Second email to customers with no response.', 'email', 5, 52, 'Completed', -13, '14:00', 'Nur Aisyah', 1],
    ['Johor SMS Final Reminder', 'Final SMS before escalation.', 'sms', 3, 72, 'Completed', -11, '10:15', 'Faizal Rahman', 1],
    ['Selangor Dialer Voice Blast', 'Dialler wave that plays the recorded reminder.', 'smart-dialer', 1, 56, 'Completed', -9, '10:00', 'Nur Aisyah', 1, 'voice-messaging'],
    ['Perak WhatsApp Reminder', 'WhatsApp reminder for balances above RM500.', 'whatsapp', 4, 40, 'Completed', -8, '15:00', 'Faizal Rahman', 1],
    ['Penang Recorded Notice', 'Recorded notice stopped after the script changed.', 'voice-messaging', 2, 48, 'Cancelled', -7, '11:30', 'Nur Aisyah', 0.35],
    ['Klang Valley AI Promise Check', 'Checks payment dates with customers who asked for more time.', 'ai-voice', 0, 54, 'Completed', -5, '09:45', 'Faizal Rahman', 1],
    ['East Coast SMS Reminder', 'Stopped by a simulated SMS gateway outage.', 'sms', 5, 50, 'Failed', -4, '09:00', 'Nur Aisyah', 0.3],
    ['Johor Instalment Email Offer', 'Offers an instalment plan to commercial accounts.', 'email', 3, 70, 'Completed', -3, '10:00', 'Faizal Rahman', 1],
    ['Selangor WhatsApp Follow-up', 'Follow-up after the dialler voice blast.', 'whatsapp', 1, 54, 'Completed', -2, '11:15', 'Nur Aisyah', 1],
    ['Penang AI Reminder', 'Paused while the conversation script is reviewed.', 'ai-voice', 2, 46, 'Paused', -1, '14:30', 'Faizal Rahman', 0.45],
    ['Klang Valley December Email', 'Year-end reminder email.', 'email', 0, 66, 'Active', 0, null, 'Nur Aisyah', 0.55],
    ['Perak AI Overdue Follow-up', 'AI follow-up for balances over 60 days.', 'ai-voice', 4, 42, 'Active', 0, null, 'Faizal Rahman', 0.4],
    ['Johor Dialer Wave 2', 'Second dialler wave for unanswered numbers.', 'smart-dialer', 3, 74, 'Active', 0, null, 'Nur Aisyah', 0.36, 'ai-voice'],
    ['East Coast Recorded Reminder', 'Recorded reminder for East Coast accounts.', 'voice-messaging', 5, 52, 'Active', 0, null, 'Faizal Rahman', 0.5],
    ['Selangor SMS Due Date Alert', 'Alert ahead of the next due date.', 'sms', 1, 58, 'Scheduled', 1, '10:00', 'Nur Aisyah', 0],
    ['Penang WhatsApp Promise Follow-up', 'Reminds customers of their promised payment date.', 'whatsapp', 2, 44, 'Scheduled', 2, '11:00', 'Faizal Rahman', 0],
    ['Klang Valley Dialer Wave 2', 'Follow-up wave with the recorded message.', 'smart-dialer', 0, 60, 'Scheduled', 4, '09:30', 'Nur Aisyah', 0, 'voice-messaging'],
    ['East Coast Instalment Email', 'Draft instalment plan offer.', 'email', 5, 48, 'Draft', null, null, 'Faizal Rahman', 0],
];

/** Average seconds between contacts in the sample history. */
const PACE = { email: 4, sms: 5, whatsapp: 6, 'ai-voice': 95, 'voice-messaging': 60, 'smart-dialer': 28 };

export const buildCampaigns = (customers, now) => SEEDS.map((seed, index) => {
    const [name, description, channel, assignmentIndex, size, status, dayOffset, time, createdBy, share, mode] = seed;
    const id = `CMP-26-${String(index + 1).padStart(4, '0')}`;
    const assignment = ASSIGNMENTS[assignmentIndex].id;
    const recipients = customers.filter(item => item.assignment === assignment && !ineligibility(item, channel)).slice(0, size).map(item => item.id);
    const processed = Math.round(recipients.length * share);
    let start = null;
    if (time) {
        const date = new Date(now + dayOffset * DAY);
        const [hours, minutes] = time.split(':').map(Number);
        start = date.setHours(hours, minutes, 0, 0);
    } else if (status === 'Active') {
        start = now - processed * PACE[channel] * 1000;
    }
    const log = Array.from({ length: processed }, (_, position) => start + Math.round((position + chance(`${id}${position}`) * 0.6) * PACE[channel] * 1000));
    const createdAt = start && start < now ? start - 3 * 3600000 : now - (index % 4 + 2) * 3600000;
    const events = [{ at: createdAt, text: 'created', tone: 'neutral' }];
    if (processed) events.push({ at: start, text: 'started', tone: 'success' });
    if (status === 'Scheduled') events.push({ at: createdAt + 600000, text: 'scheduled', tone: 'info' });
    const ending = { Completed: ['completed', 'brand'], Paused: ['paused', 'warning'], Cancelled: ['cancelled', 'neutral'], Failed: ['failed: provider connection lost (simulated)', 'danger'] }[status];
    if (ending) events.push({ at: log.at(-1) + 60000, text: ending[0], tone: ending[1] });
    const config = defaultConfig(channel);
    if (mode) config.mode = mode;
    return { id, name, description, channel, assignment, recipients, status, scheduleAt: start, createdBy, createdAt, config, log, events };
});
