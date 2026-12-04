import { Input } from '@mantine/core';
import { RichTextEditor } from '@mantine/tiptap';
import StarterKit from '@tiptap/starter-kit';
import { useEditor } from '@tiptap/react';
import { useEffect } from 'react';
import { useField } from './field-utils';
import type { FieldBase } from './field-utils';

export type RichTextFieldProps = Pick<
    FieldBase,
    'form' | 'name' | 'label' | 'description' | 'required'
> & { minHeight?: number };

export default function RichTextEditorImpl({
    form,
    name,
    label,
    description,
    required,
    minHeight = 180,
}: RichTextFieldProps) {
    const f = useField<string>({ form, name });
    const editor = useEditor({
        // Link, underline, dan blockquote sudah ada di StarterKit Tiptap 3.
        extensions: [StarterKit.configure({ link: { openOnClick: false } })],
        content: f.value ?? '',
        onUpdate: ({ editor: e }) => f.set(e.isEmpty ? '' : e.getHTML()),
        immediatelyRender: false,
    });

    // Sinkron bila nilai form diubah dari luar (reset, data awal terlambat).
    useEffect(() => {
        if (
            editor &&
            (f.value ?? '') !== (editor.isEmpty ? '' : editor.getHTML())
        ) {
            editor.commands.setContent(f.value ?? '', { emitUpdate: false });
        }
    }, [f.value, editor]);

    return (
        <Input.Wrapper
            label={label}
            description={description}
            required={required}
            error={f.error}
        >
            <RichTextEditor
                editor={editor}
                mt={4}
                styles={{ content: { minHeight } }}
            >
                <RichTextEditor.Toolbar sticky stickyOffset={0}>
                    <RichTextEditor.ControlsGroup>
                        <RichTextEditor.Bold />
                        <RichTextEditor.Italic />
                        <RichTextEditor.Underline />
                        <RichTextEditor.Strikethrough />
                    </RichTextEditor.ControlsGroup>
                    <RichTextEditor.ControlsGroup>
                        <RichTextEditor.H2 />
                        <RichTextEditor.H3 />
                        <RichTextEditor.BulletList />
                        <RichTextEditor.OrderedList />
                        <RichTextEditor.Blockquote />
                    </RichTextEditor.ControlsGroup>
                    <RichTextEditor.ControlsGroup>
                        <RichTextEditor.Link />
                        <RichTextEditor.Unlink />
                    </RichTextEditor.ControlsGroup>
                    <RichTextEditor.ControlsGroup>
                        <RichTextEditor.Undo />
                        <RichTextEditor.Redo />
                    </RichTextEditor.ControlsGroup>
                </RichTextEditor.Toolbar>
                <RichTextEditor.Content />
            </RichTextEditor>
        </Input.Wrapper>
    );
}
