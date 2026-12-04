import { createTheme } from '@mantine/core';
import type { MantineColorsTuple } from '@mantine/core';

// Palet merek persis dari AdminPanelProvider (600 = #b83336 = warna logo).
const signal: MantineColorsTuple = [
    '#fdf3f3',
    '#fbe6e6',
    '#f6cccd',
    '#ee9fa1',
    '#e06a6d',
    '#cd4549',
    '#b83336',
    '#982a2d',
    '#7d2629',
    '#682427',
];

// Stone Tailwind: abu hangat, selaras dengan tinta logo dan kertas situs.
const stone: MantineColorsTuple = [
    '#fafaf9',
    '#f5f5f4',
    '#e7e5e4',
    '#d6d3d1',
    '#a8a29e',
    '#78716c',
    '#57534e',
    '#44403c',
    '#292524',
    '#1c1917',
];

// Keterangan di bawah kolom (bukan di antara label dan kolom): kolom sebaris selalu sejajar walau keterangannya panjang pendeknya beda.
const BELOW = {
    inputWrapperOrder: ['label', 'input', 'description', 'error'],
} as const;

const FONT = "'Barlow', ui-sans-serif, system-ui, sans-serif";
const DISPLAY = "'Barlow Semi Condensed', 'Barlow', ui-sans-serif, sans-serif";

export const theme = createTheme({
    colors: { signal, gray: stone },
    black: '#1c1b1a',
    primaryColor: 'signal',
    primaryShade: 6,
    autoContrast: true,
    fontFamily: FONT,
    fontFamilyMonospace: "ui-monospace, 'SFMono-Regular', Menlo, monospace",
    headings: {
        fontFamily: DISPLAY,
        fontWeight: '600',
        sizes: {
            h1: { fontSize: '1.625rem', lineHeight: '1.2' },
            h2: { fontSize: '1.25rem', lineHeight: '1.25' },
            h3: { fontSize: '1.0625rem', lineHeight: '1.3' },
            h4: { fontSize: '0.9375rem', lineHeight: '1.35' },
        },
    },
    // Padat untuk aplikasi data: teks dasar 14px.
    fontSizes: {
        xs: '0.75rem',
        sm: '0.8125rem',
        md: '0.875rem',
        lg: '1rem',
        xl: '1.125rem',
    },
    radius: { xs: '2px', sm: '3px', md: '5px', lg: '8px', xl: '12px' },
    defaultRadius: 'sm',
    spacing: {
        xs: '0.375rem',
        sm: '0.625rem',
        md: '0.875rem',
        lg: '1.25rem',
        xl: '1.75rem',
    },
    cursorType: 'pointer',
    focusRing: 'auto',
    shadows: {
        xs: '0 1px 0 rgb(28 27 26 / 0.05)',
        sm: '0 1px 2px rgb(28 27 26 / 0.08)',
        md: '0 4px 12px -2px rgb(28 27 26 / 0.12)',
        lg: '0 12px 28px -6px rgb(28 27 26 / 0.18)',
    },
    other: {
        paper: '#f6f6f4',
        plate: '#ecebe8',
        line: '#dcdad6',
        ink: '#1c1b1a',
        steel: '#6b6661',
    },
    components: {
        Button: {
            defaultProps: { size: 'sm' },
            styles: { label: { fontWeight: 600 } },
        },
        ActionIcon: { defaultProps: { variant: 'subtle', color: 'gray' } },
        TextInput: { defaultProps: { size: 'sm', ...BELOW } },
        PasswordInput: { defaultProps: { size: 'sm', ...BELOW } },
        NumberInput: { defaultProps: { size: 'sm', ...BELOW } },
        Select: {
            defaultProps: {
                size: 'sm',
                ...BELOW,
                allowDeselect: false,
                comboboxProps: { shadow: 'md' },
            },
        },
        MultiSelect: {
            defaultProps: {
                size: 'sm',
                ...BELOW,
                comboboxProps: { shadow: 'md' },
            },
        },
        Textarea: {
            defaultProps: { size: 'sm', autosize: true, minRows: 3, ...BELOW },
        },
        DateInput: {
            defaultProps: {
                size: 'sm',
                ...BELOW,
                valueFormat: 'D MMM YYYY',
                clearable: true,
            },
        },
        DateTimePicker: {
            defaultProps: { size: 'sm', ...BELOW, clearable: true },
        },
        InputWrapper: {
            styles: {
                label: { fontWeight: 600, color: '#44403c', marginBottom: 3 },
                description: { marginTop: 4, marginBottom: 0 },
                error: { marginTop: 4 },
            },
        },
        Paper: { defaultProps: { withBorder: true, radius: 'md' } },
        Modal: {
            defaultProps: {
                centered: true,
                radius: 'md',
                overlayProps: { backgroundOpacity: 0.4, blur: 2 },
            },
            styles: {
                title: {
                    fontFamily: DISPLAY,
                    fontWeight: 600,
                    fontSize: '1.125rem',
                },
            },
        },
        Badge: {
            styles: {
                root: {
                    fontWeight: 600,
                    textTransform: 'none',
                    letterSpacing: '0.01em',
                },
            },
        },
        Tooltip: { defaultProps: { withArrow: true, openDelay: 300 } },
        Table: {
            defaultProps: {
                verticalSpacing: 7,
                horizontalSpacing: 'sm',
                highlightOnHover: true,
            },
        },
        Menu: {
            defaultProps: { shadow: 'md', radius: 'md', withArrow: false },
        },
        Popover: { defaultProps: { shadow: 'md', radius: 'md' } },
    },
});
