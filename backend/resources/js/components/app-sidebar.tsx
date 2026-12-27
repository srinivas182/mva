import { NavMain } from '@/components/nav-main';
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
    LifeBuoy,
    ListChecks,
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
    if (can?.manage) items.push({ title: 'Students', url: '/hq/students', icon: Users });
    if (can?.manage) items.push({ title: 'Exams & content', url: '/hq/exams', icon: GraduationCap });
    if (can?.manage) items.push({ title: 'Exam Day', url: '/hq/exam-days', icon: CalendarDays });
    if (can?.manage) items.push({ title: 'Exam checklist', url: '/hq/exam-checklist', icon: ListChecks });
    if (can?.manage) items.push({ title: 'Outcomes', url: '/hq/outcomes', icon: TrendingUp });
    if (can?.manage) items.push({ title: 'Question supply', url: '/hq/supply', icon: Layers });
    if (can?.manage) items.push({ title: 'Question quality', url: '/hq/items', icon: Gauge });
    if (can?.manage) items.push({ title: 'Dream-college goals', url: '/hq/targets', icon: Target });
    if (can?.manage) items.push({ title: 'Improvement promise', url: '/hq/promise', icon: HeartHandshake });
    if (can?.manage) items.push({ title: 'Glossary', url: '/hq/glossary', icon: Languages });
    if (can?.manage) items.push({ title: 'Languages', url: '/hq/languages', icon: Languages }); // Sprint 24D
    if (can?.manage) items.push({ title: 'Security', url: '/hq/security', icon: ShieldCheck }); // Sprint 26
    if (can?.manage) items.push({ title: 'Pilots', url: '/hq/pilots', icon: FlaskConical });
    if (can?.manage) items.push({ title: 'System health', url: '/hq/system', icon: Activity });
    if (can?.review) items.push({ title: 'Review queue', url: '/review', icon: ClipboardCheck });
    if (can?.review) items.push({ title: 'Templates', url: '/review/templates', icon: Variable });
    if (can?.review) items.push({ title: 'Doubts to check', url: '/review/doubts', icon: MessageCircleQuestion });
    if (can?.review) items.push({ title: 'Student reports', url: '/hq/reports', icon: FlagTriangleRight });
    if (can?.review) items.push({ title: 'Contributions', url: '/hq/contributions', icon: Inbox });
    if (can?.review) items.push({ title: 'Lessons', url: '/lessons', icon: Clapperboard });
    if (can?.review) items.push({ title: '3D models', url: '/models', icon: Box });
    if (can?.manage) items.push({ title: 'Integrations', url: '/hq/integrations', icon: PlugZap });
    if (can?.manage) items.push({ title: 'Website', url: '/hq/site', icon: Globe });
    if (can?.manage) items.push({ title: 'Payments and packages', url: '/hq/billing', icon: IndianRupee });
    if (can?.manage) items.push({ title: 'Referrals and partners', url: '/hq/referrals', icon: Handshake });
    if (can?.manage) items.push({ title: 'Partner payouts', url: '/hq/payouts', icon: Banknote });
    if (can?.manage) items.push({ title: 'Sponsors', url: '/hq/sponsors', icon: HandHeart });
    if (can?.manage) items.push({ title: 'Colleges, mentors and groups', url: '/hq/college-settings', icon: Settings2 });
    if (can?.manage) items.push({ title: 'MVA mentors', url: '/hq/mentors', icon: HeartHandshake });
    if (can?.manage) items.push({ title: 'Study groups', url: '/hq/groups', icon: UsersRound });
    if (can?.manage) items.push({ title: 'Counsellors', url: '/hq/counsellors', icon: LifeBuoy });
    if (can?.manage) items.push({ title: 'Counsellor referrals', url: '/hq/counsellor-referrals', icon: LifeBuoy });
    if (can?.manage) items.push({ title: 'Misuse alerts', url: '/hq/misuse', icon: ShieldAlert });
    if (can?.manage) items.push({ title: 'Parents on WhatsApp', url: '/hq/parents', icon: MessagesSquare });
    if (can?.manage) items.push({ title: 'Unit economics', url: '/hq/economics', icon: Wallet });
    if (can?.manage) items.push({ title: 'Planner and practice', url: '/hq/planner', icon: CalendarDays });
    if (can?.manage) items.push({ title: 'Tests and mastery', url: '/hq/tests', icon: ClipboardCheck });
    if (can?.manage) items.push({ title: 'Visual scores', url: '/hq/visuals', icon: Sparkles });
    if (can?.manage) items.push({ title: 'Admission', url: '/hq/admission', icon: School });
    if (can?.manage) items.push({ title: 'AI teachers', url: '/hq/teachers', icon: GraduationCap });
    if (can?.manage) items.push({ title: 'Voice and presenter', url: '/hq/media', icon: Mic });
    if (can?.manage) items.push({ title: 'Video provider test', url: '/hq/video-test', icon: Signal });
    if (can?.manage) items.push({ title: 'Team', url: '/hq/team', icon: UserCog });
    if (can?.manage) items.push({ title: 'Audit log', url: '/hq/audit', icon: ScrollText });
    if (can?.review) items.push({ title: 'Gate 1', url: '/gate', icon: Flag });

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
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
