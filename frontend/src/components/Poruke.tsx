// poruke o uspjehu i gresci; podrucja postoje stalno da ih citac zaslona najavi
function Poruke({ radnja }: { radnja: { uspjeh: string; greska: string } }) {
  return (
    <>
      <div role="status">{radnja.uspjeh && <p className="uspjeh">{radnja.uspjeh}</p>}</div>
      <div role="alert">{radnja.greska && <p className="neuspjeh">{radnja.greska}</p>}</div>
    </>
  )
}

export default Poruke
