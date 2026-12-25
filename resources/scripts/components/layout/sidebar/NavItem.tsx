import { HugeiconsIcon, type IconSvgElement } from '@hugeicons/react';
import { memo } from 'react';
import { NavLink } from 'react-router-dom';

import Can from '@/components/elements/Can';
import { useTranslation } from '@/i18n/I18nProvider';

interface RenderedNavItem {
    to: string;
    icon: IconSvgElement;
    text: string;
    itemRef: React.RefObject<HTMLAnchorElement | null>;
    end: boolean;
    lastItem?: boolean;
    permission?: string | string[];
    onNavClick?: () => void;
    hardNav?: boolean;
    badge?: boolean;
}

const NavItem = memo(({ to, icon, text, itemRef, end, permission, onNavClick, hardNav, badge }: RenderedNavItem) => {
    const { t } = useTranslation();
    const isExternal = /^https?:\/\//i.test(to);
    const badgeLabel = t('ui.server.software.update.update_available');
    const className = 'nav-item flex items-center duration-200 select-none font-medium relative opacity-40 ';
    const content = (
        <>
            <HugeiconsIcon className='nav-icon size-5 shrink-0 transition-transform' strokeWidth={2} icon={icon} />
            <p className='nav-text min-w-0 truncate text-sm transition-transform'>{text}</p>
            {badge && (
                <span
                    role='img'
                    aria-label={badgeLabel}
                    title={badgeLabel}
                    className='nav-badge ml-auto mr-2 size-2 shrink-0 rounded-full bg-hydro-500'
                />
            )}
        </>
    );
    const navLink = isExternal ? (
        <a
            href={to}
            className={className}
            ref={itemRef}
            draggable={false}
            onClick={onNavClick}
            target='_blank'
            rel='noreferrer'
            title={text}
        >
            {content}
        </a>
    ) : hardNav ? (
        <a href={to} className={className} ref={itemRef} draggable={false} onClick={onNavClick}>
            {content}
        </a>
    ) : (
        <NavLink
            to={to}
            end={end}
            className={className}
            ref={itemRef}
            draggable={false}
            onClick={onNavClick}
            title={text}
        >
            {content}
        </NavLink>
    );

    // if permission specified, wrap in Can component
    if (permission) {
        return (
            <Can action={permission} matchAny>
                {navLink}
            </Can>
        );
    }

    return navLink;
});

NavItem.displayName = 'NavItem';

export default NavItem;
