import { Component } from 'react';

export default class ErrorBoundary extends Component {
  constructor(props) {
    super(props);
    this.state = { erreur: null };
  }

  static getDerivedStateFromError(erreur) {
    return { erreur };
  }

  render() {
    if (this.state.erreur) {
      return (
        <div className="erreur-boundary" role="alert">
          <h1>Une erreur est survenue</h1>
          <p>{String(this.state.erreur?.message || this.state.erreur)}</p>
          <button type="button" onClick={() => window.location.reload()}>Recharger la page</button>
        </div>
      );
    }
    return this.props.children;
  }
}
