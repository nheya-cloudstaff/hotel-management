import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface ModuleNavItem {
    key: string;
    title: string;
    url: string;
}

export interface ModuleNavGroup {
    title: string;
    items: ModuleNavItem[];
}

export interface Property {
    name: string;
    location: string;
    business_date: string;
    timezone: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    property: Property;
    navigation: ModuleNavGroup[];
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: 'manager' | 'receptionist' | 'housekeeper';
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
