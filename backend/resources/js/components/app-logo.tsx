import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-9 items-center justify-center rounded-lg bg-white/10">
                <AppLogoIcon className="h-6 w-auto" />
            </div>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-[15px] font-bold text-white">Mayura</span>
                <span className="text-sidebar-foreground truncate text-xs">Virtual Academy · HQ</span>
            </div>
        </>
    );
}
