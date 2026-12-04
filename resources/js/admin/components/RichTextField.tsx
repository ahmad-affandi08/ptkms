import { Input, Skeleton } from '@mantine/core';
import { lazy, Suspense } from 'react';
import type { RichTextFieldProps } from './RichTextEditorImpl';

// Tiptap berat (~350 KB): hanya terunduh pada halaman yang benar-benar memakai editor.
const Editor = lazy(() => import('./RichTextEditorImpl'));

/** Editor Tiptap; nilai berupa HTML (kosong `''`). Isi dirender situs publik lewat `.prose-kms`. */
export function RichTextField(props: RichTextFieldProps) {
    return (
        <Suspense
            fallback={
                <Input.Wrapper
                    label={props.label}
                    description={props.description}
                    required={props.required}
                >
                    <Skeleton mt={4} h={props.minHeight ?? 180} />
                </Input.Wrapper>
            }
        >
            <Editor {...props} />
        </Suspense>
    );
}

export type { RichTextFieldProps };
