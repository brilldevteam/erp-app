"use client"

import {
  BadgeCheck,
  ChevronsUpDown,
  LogOut,
  Moon,
  Sun,
  Monitor,
  ShieldCheck,
  LayoutGrid,
} from "lucide-react"
import { useTranslation } from 'react-i18next'
import { LanguageSwitcher } from './language-switcher'

import {
  Avatar,
  AvatarFallback,
  AvatarImage,
} from "@/components/ui/avatar"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu"
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from "@/components/ui/sidebar"
import {User} from "@/types";
import {Link, router, usePage} from "@inertiajs/react";
import {useTheme} from "next-themes";
import { Button } from "@/components/ui/button";
import { getImagePath } from "@/utils/helpers";
import React from "react";
import { useWorkspaceMode } from "@/hooks/use-workspace";
import { PageProps } from "@/types";



export function NavUser({
  user,
  inHeader = false,
}: {
  user: User
  inHeader?: boolean
}) {
  const { isMobile } = useSidebar()
  const {setTheme} = useTheme()
  const { i18n, t } = useTranslation()
  const { auth } = usePage<PageProps>().props
  const { mode: navMode, eligible, setMode: setNavMode } = useWorkspaceMode()

  React.useEffect(() => {
    if (user.lang) {
      i18n.changeLanguage(user.lang)
    }
  }, [user.lang])

  if (inHeader) {
    return (
      <div className="flex shrink-0 items-center gap-1 sm:gap-2 md:gap-3">
        <LanguageSwitcher />

        <DropdownMenu>
        <DropdownMenuTrigger asChild>
          <Button variant="ghost" className="flex h-9 items-center gap-2 rounded-lg px-0.5 transition-colors hover:bg-accent sm:px-2">
            <Avatar className="h-8 w-8 rounded-full ring-2 ring-gray-200 dark:ring-gray-700">
              {(user as any).avatar && <AvatarImage src={getImagePath((user as any).avatar)} alt={user.name} />}
              <AvatarFallback className="bg-primary/10 text-primary rounded-full font-semibold">{user.name?.charAt(0)?.toUpperCase()}</AvatarFallback>
            </Avatar>
            <div className="hidden md:flex flex-col items-start">
              <span className="text-sm font-medium leading-none">{user.name}</span>
              <span className="text-xs text-muted-foreground leading-none mt-0.5">{(user as any).is_platform_support ? ((user as any).roles?.includes('support-manager') ? 'Support Manager' : 'Agent') : ((user as any).type || 'User')}</span>
            </div>
            <ChevronsUpDown className="hidden h-4 w-4 text-muted-foreground sm:block" />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" className="w-56 sm:w-64 max-w-[calc(100vw-1rem)] rounded-xl shadow-lg border-gray-200/50 dark:border-gray-700/50">
          <DropdownMenuLabel className="pb-2">
            <div className="flex items-center gap-3">
              <Avatar className="h-10 w-10 shrink-0 rounded-full ring-2 ring-gray-200 dark:ring-gray-700">
                {(user as any).avatar && <AvatarImage src={getImagePath((user as any).avatar)} alt={user.name} />}
                <AvatarFallback className="bg-primary/10 text-primary rounded-full font-semibold">{user.name?.charAt(0)?.toUpperCase()}</AvatarFallback>
              </Avatar>
              <div className="flex flex-col space-y-1 overflow-hidden">
                <p className="text-sm font-semibold truncate">{user.name}</p>
                <p className="text-xs text-muted-foreground truncate">{user.email}</p>
              </div>
            </div>
          </DropdownMenuLabel>
          <DropdownMenuSeparator />
          <DropdownMenuGroup>
            {auth.user?.permissions?.includes('manage-profile') && (
              <DropdownMenuItem asChild className="cursor-pointer">
                <Link href={route('profile.edit')}>
                  <BadgeCheck className="me-2 h-4 w-4 shrink-0" />
                  <span className="truncate">{t('Edit Profile')}</span>
                </Link>
              </DropdownMenuItem>
            )}
            {auth.user?.permissions?.includes('change-password-profile') && (
              <DropdownMenuItem asChild className="cursor-pointer">
                <Link href={route('security.index')}>
                  <ShieldCheck className="mr-2 h-4 w-4" />
                  {t('Security Settings')}
                </Link>
              </DropdownMenuItem>
            )}
          </DropdownMenuGroup>
          {eligible && (
            <>
              <DropdownMenuSeparator />
              <DropdownMenuItem className="cursor-pointer" onClick={() => setNavMode(navMode === 'workspace' ? 'classic' : 'workspace')}>
                <LayoutGrid className="mr-2 h-4 w-4" />
                {navMode === 'workspace' ? t('Use the classic menu') : t('Try the workspace menu (beta)')}
              </DropdownMenuItem>
            </>
          )}
          <DropdownMenuSeparator />
          <DropdownMenuItem asChild className="cursor-pointer text-red-600 dark:text-red-300 focus:text-red-600 dark:hover:text-red-300 focus:bg-red-50 dark:hover:bg-red-950/40 dark:focus:bg-red-950/20">
            <Link
              className="w-full flex items-center"
              href={route("logout")}
              method={"post"}
              as={"button"}
            >
              <LogOut className="me-2 h-4 w-4 shrink-0" />
              <span className="truncate">{t('Log out')}</span>
            </Link>
          </DropdownMenuItem>
        </DropdownMenuContent>
        </DropdownMenu>
      </div>
    )
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <SidebarMenuButton
              size="lg"
              className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
            >
              <Avatar className="h-8 w-8 rounded-md">
                {(user as any).avatar && <AvatarImage src={getImagePath((user as any).avatar)} alt={user.name} />}
                <AvatarFallback className="rounded-md">{user.name?.charAt(0)?.toUpperCase()}</AvatarFallback>
              </Avatar>
              <div className="grid flex-1 text-start text-sm leading-tight">
                <span className="truncate font-semibold">{user.name}</span>
                <span className="truncate text-xs">{user.email}</span>
              </div>
              <ChevronsUpDown className="ms-auto size-4" />
            </SidebarMenuButton>
          </DropdownMenuTrigger>
          <DropdownMenuContent
            className="w-[--radix-dropdown-menu-trigger-width] min-w-56 rounded-lg"
            side={isMobile ? "bottom" : "right"}
            align="end"
            sideOffset={4}
          >
            <DropdownMenuLabel className="p-0 font-normal">
              <div className="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                <Avatar className="h-8 w-8 rounded-md">
                  {(user as any).avatar && <AvatarImage src={getImagePath((user as any).avatar)} alt={user.name} />}
                  <AvatarFallback className="rounded-md">{user.name?.charAt(0)?.toUpperCase()}</AvatarFallback>
                </Avatar>
                <div className="grid flex-1 text-start text-sm leading-tight">
                  <span className="truncate font-semibold">{user.name}</span>
                  <span className="truncate text-xs">{user.email}</span>
                </div>
              </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
              {auth.user?.permissions?.includes('manage-profile') && (
                <DropdownMenuItem asChild>
                  <Link href={route('profile.edit')}>
                    <BadgeCheck className="me-2 h-4 w-4" />
                    {t('Edit Profile')}
                  </Link>
                </DropdownMenuItem>
              )}
              {auth.user?.permissions?.includes('change-password-profile') && (
                <DropdownMenuItem asChild>
                  <Link href={route('security.index')}>
                    <ShieldCheck className="mr-2 h-4 w-4" />
                    {t('Security Settings')}
                  </Link>
                </DropdownMenuItem>
              )}
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
              <DropdownMenuItem onClick={() => setTheme("light")}>
                <Sun className="me-2 h-4 w-4" />
                {t('Light')}
              </DropdownMenuItem>
              <DropdownMenuItem onClick={() => setTheme("dark")}>
                <Moon className="me-2 h-4 w-4" />
                {t('Dark')}
              </DropdownMenuItem>
              <DropdownMenuItem onClick={() => setTheme("system")}>
                <Monitor className="me-2 h-4 w-4" />
                {t('System')}
              </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            {eligible && (
              <>
                <DropdownMenuItem onClick={() => setNavMode(navMode === 'workspace' ? 'classic' : 'workspace')}>
                  <LayoutGrid className="mr-2 h-4 w-4" />
                  {navMode === 'workspace' ? t('Use the classic menu') : t('Try the workspace menu (beta)')}
                </DropdownMenuItem>
                <DropdownMenuSeparator />
              </>
            )}
            <DropdownMenuGroup>
              <DropdownMenuLabel className="px-2 py-1.5 text-sm font-semibold">{t('Language')}</DropdownMenuLabel>
              <div className="px-2">
                <LanguageSwitcher />
              </div>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />

            <DropdownMenuItem asChild>
              <Link
                  className="w-full"
                  href={route("logout")}
                  method={"post"}
                  as={"button"}
              >
                <LogOut className="me-2 h-4 w-4" />
                {t('Log out')}
              </Link>
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
