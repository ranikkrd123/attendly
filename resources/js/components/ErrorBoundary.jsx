import { Component } from 'react';
import { Button } from 'react-bootstrap';

/** Keeps the menu usable when one page fails, for example when it cannot be downloaded. */
export default class ErrorBoundary extends Component {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        if (!this.state.failed) return this.props.children;

        return (
            <div className="text-center py-5">
                <h1 className="page-title mb-2">This page could not be opened</h1>
                <p className="text-muted">Check your internet connection and try again.</p>
                <Button onClick={() => window.location.reload()}>Try again</Button>
            </div>
        );
    }
}
