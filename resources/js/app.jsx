import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import App from './AppRoutes';
import AppStatus from './components/pwa/AppStatus';
import { startPwa } from './utils/pwa';
import '../css/app.css';

startPwa();

const rootElement = document.getElementById('root');

if (rootElement) {
    createRoot(rootElement).render(
        <StrictMode>
            <AppStatus />
            <App />
        </StrictMode>
    );
}
