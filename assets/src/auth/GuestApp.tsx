import { useState } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router';
import { bootstrap } from '../bootstrap';
import { I18nProvider } from '../i18n';
import { AuthLayout } from './AuthLayout';
import { ForgotPasswordPage } from './ForgotPasswordPage';
import { LoginPage } from './LoginPage';
import { ResetPasswordPage } from './ResetPasswordPage';
import { TwoFactorPage } from './TwoFactorPage';

const STORED = 'catlyn-workspace-language';

/** Everything a signed-out visitor can see. */
export function GuestApp() {
  const [language, setLanguage] = useState(() => localStorage.getItem(STORED) ?? bootstrap.language ?? 'en');
  const choose = (l: string) => {
    localStorage.setItem(STORED, l);
    document.documentElement.lang = l;
    setLanguage(l);
  };

  return (
    <I18nProvider language={language}>
      <BrowserRouter basename={bootstrap.basePath}>
        <AuthLayout language={language} onLanguage={choose}>
          <Routes>
            <Route path="login" element={<LoginPage />} />
            <Route path="login/forgot" element={<ForgotPasswordPage />} />
            <Route path="login/reset/:token" element={<ResetPasswordPage />} />
            <Route path="login/2fa" element={<TwoFactorPage />} />
            <Route path="*" element={<Navigate to="/login" replace />} />
          </Routes>
        </AuthLayout>
      </BrowserRouter>
    </I18nProvider>
  );
}
