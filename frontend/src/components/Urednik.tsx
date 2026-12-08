import { EditorContent, useEditor, useEditorState } from '@tiptap/react'
import StarterKit from '@tiptap/starter-kit'

type Props = { pocetni: string; naPromjenu: (html: string) => void; greska?: string }

// Rich text editor (Tiptap). Nudi samo oblikovanje koje poslužitelj dopušta
// (p, strong, em, h2, h3, ul, ol, li, blockquote, a); HTML svejedno čisti poslužitelj.
function Urednik({ pocetni, naPromjenu, greska }: Props) {
  const urednik = useEditor({
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        code: false,
        codeBlock: false,
        horizontalRule: false,
        strike: false,
        underline: false,
        link: { openOnClick: false },
      }),
    ],
    content: pocetni,
    editorProps: {
      attributes: {
        role: 'textbox',
        'aria-multiline': 'true',
        'aria-labelledby': 'sadrzaj-oznaka',
        class: 'urednik-tekst',
      },
    },
    onUpdate: ({ editor }) => naPromjenu(editor.isEmpty ? '' : editor.getHTML()),
  })

  // koji je gumb trenutno ukljucen
  const aktivno = useEditorState({
    editor: urednik,
    selector: ({ editor }) => ({
      podebljano: editor?.isActive('bold') ?? false,
      kurziv: editor?.isActive('italic') ?? false,
      naslov: editor?.isActive('heading', { level: 2 }) ?? false,
      popis: editor?.isActive('bulletList') ?? false,
      brojevi: editor?.isActive('orderedList') ?? false,
      citat: editor?.isActive('blockquote') ?? false,
      poveznica: editor?.isActive('link') ?? false,
    }),
  })

  if (!urednik) return null
  const naredba = () => urednik.chain().focus()

  function poveznica() {
    if (aktivno?.poveznica) {
      naredba().unsetLink().run()
      return
    }
    const adresa = window.prompt('Adresa poveznice (https://...)')?.trim()
    if (adresa && /^(https?:\/\/|mailto:)/i.test(adresa)) naredba().setLink({ href: adresa }).run()
  }

  const gumbi = [
    { naziv: 'Podebljano', ukljuceno: aktivno?.podebljano, klik: () => naredba().toggleBold().run() },
    { naziv: 'Kurziv', ukljuceno: aktivno?.kurziv, klik: () => naredba().toggleItalic().run() },
    { naziv: 'Podnaslov', ukljuceno: aktivno?.naslov, klik: () => naredba().toggleHeading({ level: 2 }).run() },
    { naziv: 'Popis', ukljuceno: aktivno?.popis, klik: () => naredba().toggleBulletList().run() },
    { naziv: 'Numerirani popis', ukljuceno: aktivno?.brojevi, klik: () => naredba().toggleOrderedList().run() },
    { naziv: 'Citat', ukljuceno: aktivno?.citat, klik: () => naredba().toggleBlockquote().run() },
    { naziv: 'Poveznica', ukljuceno: aktivno?.poveznica, klik: poveznica },
  ]

  return (
    <div className="polje">
      <span id="sadrzaj-oznaka" className="oznaka">Sadržaj</span>
      <div className="alatna-traka" role="group" aria-label="Oblikovanje teksta">
        {gumbi.map((g) => (
          <button key={g.naziv} type="button" aria-pressed={g.ukljuceno ?? false} onClick={g.klik}>
            {g.naziv}
          </button>
        ))}
      </div>
      <EditorContent editor={urednik} />
      {greska && <p className="greska">{greska}</p>}
    </div>
  )
}

export default Urednik
