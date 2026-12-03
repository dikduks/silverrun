import React from 'react';
import { createRoot } from 'react-dom/client';
import '@fontsource-variable/inter';
import '../css/app.css';
import { App } from './console';
import { StageScreen } from './stage';
import { stageUrl } from './api';

createRoot(document.getElementById('root')!).render(<React.StrictMode>
    {location.pathname.replace(/\/$/, '') === stageUrl ? <StageScreen/> : <App/>}
</React.StrictMode>);
