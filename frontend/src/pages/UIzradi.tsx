type Props = {
  naslov: string
  poruka?: string
}

function UIzradi({ naslov, poruka = 'Ova stranica je u izradi.' }: Props) {
  return (
    <>
      <h1>{naslov}</h1>
      <p>{poruka}</p>
    </>
  )
}

export default UIzradi
