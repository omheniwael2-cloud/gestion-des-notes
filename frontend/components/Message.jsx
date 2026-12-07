export default function Message({ erreur, succes }) {
  return (
    <>
      {erreur && <p className="erreur" role="alert">{erreur}</p>}
      {succes && <p className="succes">{succes}</p>}
    </>
  );
}
