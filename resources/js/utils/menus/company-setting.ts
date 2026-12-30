import { Building,SettingsIcon, Mail, DollarSign, Bot, MonitorDown } from 'lucide-react';

export interface SettingMenuItem {
  order: number;
  title: string;
  href: string;
  icon: any;
  permission: string;
  component: string;
}

export const getCompanySettings = (t: (key: string) => string): SettingMenuItem[] => [
  {
    order: 20,
    title: t('System Settings'),
    href: '#system-settings',
    icon: SettingsIcon,
    permission: 'manage-system-settings',
    component: 'system-settings'
  },
  {
    order: 30,
    title: t('Company Settings'),
    href: '#company-settings',
    icon: Building,
    permission: 'manage-company-settings',
    component: 'company-settings'
  },
  {
    order: 35,
    title: t('AI Agent Settings'),
    href: '#ai-agent-settings',
    icon: Bot,
    permission: 'manage-ai-agent-settings',
    component: 'ai-agent-settings'
  },
  {
    order: 40,
    title: t('Currency Settings'),
    href: '#currency-settings',
    icon: DollarSign,
    permission: 'manage-currency-settings',
    component: 'currency-settings'
  },
  // No Email Settings for companies: all company email is sent through the super admin's central SMTP.
  {
    order: 510,
    title: t('Email Notification Settings'),
    href: '#email-notification-settings',
    icon: Mail,
    permission: 'manage-email-notification-settings',
    component: 'email-notification-settings'
  },
  {
    // Install the ERP as an app on this device; open to anyone who can open Settings.
    order: 600,
    title: t('Install app'),
    href: '#install-app-settings',
    icon: MonitorDown,
    permission: 'manage-settings',
    component: 'install-app-settings'
  }
];
