import { type NavGroup, NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    BadgeCheck,
    Banknote,
    Box,
    CalendarDays,
    Clapperboard,
    ClipboardCheck,
    FilePlus2,
    Flag,
    FlagTriangleRight,
    FlaskConical,
    Gauge,
    Globe,
    GraduationCap,
    HandHeart,
    Handshake,
    HeartHandshake,
    Inbox,
    IndianRupee,
    Languages,
    Layers,
    LayoutGrid,
    LibraryBig,
    LifeBuoy,
    ListChecks,
    ListTodo,
    MessageCircleQuestion,
    MessagesSquare,
    Mic,
    PlugZap,
    QrCode,
    School,
    ScrollText,
    Settings2,
    ShieldAlert,
    ShieldCheck,
    Signal,
    Sparkles,
    Target,
    Ticket,
    TrendingUp,
    UserCog,
    Users,
    UsersRound,
    Variable,
    Wallet,
} from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { can } = usePage<SharedData>().props;
    const home = can?.partner ? '/partner' : can?.faculty ? '/faculty' : '/dashboard';
    const items: NavItem[] =
        (can?.faculty || can?.mentor || can?.counsellor) && !can?.partner
            ? []
            : [{ title: can?.partner ? 'Home' : 'Dashboard', url: home, icon: LayoutGrid }];
    // Sprint 9B: the partner portal.
    if (can?.faculty) items.push({ title: 'My batches', url: '/faculty', icon: GraduationCap });
    if (can?.mentor) items.push({ title: 'My mentees', url: '/mentor', icon: HeartHandshake });
    if (can?.counsellor) items.push({ title: 'Counsellor', url: '/counsellor', icon: LifeBuoy });
    // Sprint 13: contributors (subject experts and partner college lecturers).
    if (can?.contribute) items.push({ title: 'Contribute', url: '/contribute', icon: FilePlus2 });
    const college = can?.partner && !can?.sponsor; // Sprint 11: sponsors see their sponsorships, seats and reports only
    if (college) items.push({ title: 'Students', url: '/partner/students', icon: Users });
    if (college) items.push({ title: 'College students', url: '/partner/college-students', icon: BadgeCheck });
    if (college) items.push({ title: 'Code and poster', url: '/partner/codes', icon: QrCode });
    if (can?.partner) items.push({ title: can?.sponsor ? 'Bulk seats' : 'Seats', url: '/partner/seats', icon: Ticket });
    if (college) items.push({ title: 'Batches', url: '/partner/batches', icon: School });
    if (college) items.push({ title: 'Principal report', url: '/partner/report', icon: ClipboardCheck });
    if (college) items.push({ title: 'Mentors', url: '/partner/mentors', icon: HeartHandshake });
    if (college && can?.partnerMoney) items.push({ title: 'Payouts', url: '/partner/payouts', icon: Wallet });
    if (can?.partnerMoney) items.push({ title: 'Team', url: '/partner/team', icon: UserCog });
    if (can?.partner) items.push({ title: can?.sponsor ? 'Sponsor terms' : 'Partner terms', url: '/partner/terms', icon: ScrollText });
    // Sprint 28A: HQ and subject staff see a few named groups instead of about 50 links in one list.
    if (can?.review) items.push({ title: 'Content Studio', url: '/studio', icon: LibraryBig });
    if (can?.review) items.push({ title: 'My work', url: '/studio/my-work', icon: ListTodo }); // Sprint 28B
    const m = !!can?.manage;
    const r = !!can?.review;
    const pick = (list: [boolean, NavItem][]) => list.filter(([ok]) => ok).map(([, item]) => item);
    const groups: NavGroup[] = [
        { label: 'Platform', items },
        {
            label: 'Content',
            items: pick([
                [m, { title: 'Exams and syllabus', url: '/hq/exams', icon: GraduationCap }],
                [r, { title: 'Review queue', url: '/review', icon: ClipboardCheck }],
                [r, { title: 'Student reports', url: '/hq/reports', icon: FlagTriangleRight }],
                [r, { title: 'Lessons and 3D scenes', url: '/lessons', icon: Clapperboard }],
                [r, { title: '3D models', url: '/models', icon: Box }],
                [m, { title: 'Visual scores', url: '/hq/visuals', icon: Sparkles }],
                [r, { title: 'Templates', url: '/review/templates', icon: Variable }],
                [r, { title: 'Contributions', url: '/hq/contributions', icon: Inbox }],
                [r, { title: 'Doubts to check', url: '/review/doubts', icon: MessageCircleQuestion }],
                [m, { title: 'Question supply', url: '/hq/supply', icon: Layers }],
                [m, { title: 'Question quality', url: '/hq/items', icon: Gauge }],
                [m, { title: 'Glossary', url: '/hq/glossary', icon: Languages }],
                [m, { title: 'Languages', url: '/hq/languages', icon: Languages }],
                [r, { title: 'Gate 1', url: '/gate', icon: Flag }],
            ]),
        },
        {
            label: 'Students and learning',
            items: pick([
                [m, { title: 'Students', url: '/hq/students', icon: Users }],
                [m, { title: 'Planner and practice', url: '/hq/planner', icon: CalendarDays }],
                [m, { title: 'Tests and mastery', url: '/hq/tests', icon: ClipboardCheck }],
                [m, { title: 'Exam Day', url: '/hq/exam-days', icon: CalendarDays }],
                [m, { title: 'Exam checklist', url: '/hq/exam-checklist', icon: ListChecks }],
                [m, { title: 'Dream-college goals', url: '/hq/targets', icon: Target }],
                [m, { title: 'Admission', url: '/hq/admission', icon: School }],
                [m, { title: 'Improvement promise', url: '/hq/promise', icon: HeartHandshake }],
                [m, { title: 'Outcomes', url: '/hq/outcomes', icon: TrendingUp }],
                [m, { title: 'Pilots', url: '/hq/pilots', icon: FlaskConical }],
            ]),
        },
        {
            label: 'Colleges, partners and care',
            items: pick([
                [m, { title: 'Referrals and partners', url: '/hq/referrals', icon: Handshake }],
                [m, { title: 'Sponsors', url: '/hq/sponsors', icon: HandHeart }],
                [m, { title: 'Colleges, mentors and groups', url: '/hq/college-settings', icon: Settings2 }],
                [m, { title: 'MVA mentors', url: '/hq/mentors', icon: HeartHandshake }],
                [m, { title: 'Study groups', url: '/hq/groups', icon: UsersRound }],
                [m, { title: 'Counsellors', url: '/hq/counsellors', icon: LifeBuoy }],
                [m, { title: 'Counsellor referrals', url: '/hq/counsellor-referrals', icon: LifeBuoy }],
                [m, { title: 'Parents on WhatsApp', url: '/hq/parents', icon: MessagesSquare }],
            ]),
        },
        {
            label: 'Money',
            items: pick([
                [m, { title: 'Payments and packages', url: '/hq/billing', icon: IndianRupee }],
                [m, { title: 'Partner payouts', url: '/hq/payouts', icon: Banknote }],
                [m, { title: 'Unit economics', url: '/hq/economics', icon: Wallet }],
            ]),
        },
        {
            label: 'AI, voice and video',
            items: pick([
                [m, { title: 'AI teachers', url: '/hq/teachers', icon: GraduationCap }],
                [m, { title: 'Voice', url: '/hq/media', icon: Mic }],
                [m, { title: 'Video provider test', url: '/hq/video-test', icon: Signal }],
                [m, { title: 'Integrations', url: '/hq/integrations', icon: PlugZap }],
            ]),
        },
        {
            label: 'Website, team and safety',
            items: pick([
                [m, { title: 'Website', url: '/hq/site', icon: Globe }],
                [m, { title: 'Team', url: '/hq/team', icon: UserCog }],
                [m, { title: 'Security', url: '/hq/security', icon: ShieldCheck }],
                [m, { title: 'Misuse alerts', url: '/hq/misuse', icon: ShieldAlert }],
                [m, { title: 'System health', url: '/hq/system', icon: Activity }],
                [m, { title: 'Audit log', url: '/hq/audit', icon: ScrollText }],
            ]),
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
