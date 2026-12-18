import { type NavItem } from '@/types';
import {
  Bird,
  BotIcon,
  FileText,
  Filter,
  Flag,
  HashIcon,
  House,
  Layers,
  Lightbulb,
  Megaphone,
  Moon,
  Newspaper,
  Radio,
  ScrollText,
  ShieldAlert,
  ShieldBan,
  ShieldCheck,
  TrendingUp,
  Tv,
  UserX,
  Users,
} from '@lucide/vue';

export interface AdminNavGroup {
  label: string;
  items: NavItem[];
}

// The admin menu, shared by the sidebar and the admin dashboard so the two
// cannot drift apart. route('admin.*') only exists in the `admin` Ziggy group,
// so this is a function: call it only once `isAdmin` is known to be true.
export function adminNavGroups(): AdminNavGroup[] {
  return [
    { label: 'Admin', items: [{ title: 'Dashboard', href: route('admin.dashboard'), icon: ShieldCheck }] },
    {
      label: 'People',
      items: [
        { title: 'Users', href: route('admin.users.index'), icon: Users },
        { title: 'Void users', href: route('admin.void-users.index'), icon: UserX },
        { title: 'Dormant users', href: route('admin.dormant-users.index'), icon: Moon },
        { title: 'User Reports', href: route('admin.reports.index'), icon: Flag },
        { title: 'Bans', href: route('admin.bans.index'), icon: ShieldBan },
      ],
    },
    {
      label: 'Growth',
      items: [
        { title: 'Funnel', href: route('admin.funnel.index'), icon: Filter },
        { title: 'Growth', href: route('admin.growth.index'), icon: TrendingUp },
      ],
    },
    {
      label: 'Content',
      items: [
        { title: 'Overlays', href: route('admin.templates.index'), icon: Layers },
        { title: 'Ducks', href: route('admin.ducks.index'), icon: Bird },
      ],
    },
    {
      label: 'Live',
      items: [
        { title: 'Live now', href: route('admin.live.index'), icon: Tv },
        { title: 'Events', href: route('admin.events.index'), icon: Radio },
        { title: 'Tokens', href: route('admin.tokens.index'), icon: HashIcon },
        { title: 'Twitch Bot', href: route('admin.twitchbot.index'), icon: BotIcon },
      ],
    },
    {
      label: 'Outreach',
      items: [
        { title: 'Announcements', href: route('admin.announcements.index'), icon: Megaphone },
        { title: 'Updates', href: route('admin.updates.index'), icon: Newspaper },
        { title: 'Highlights', href: route('admin.highlights.index'), icon: Lightbulb },
      ],
    },
    {
      label: 'Security',
      items: [
        { title: 'Sessions', href: route('admin.sessions.index'), icon: House },
        { title: 'Access Logs', href: route('admin.logs.index'), icon: ScrollText },
        { title: 'Audit Log', href: route('admin.audit.index'), icon: FileText },
        { title: 'Lockdown', href: route('admin.lockdown.index'), icon: ShieldAlert },
      ],
    },
  ];
}
