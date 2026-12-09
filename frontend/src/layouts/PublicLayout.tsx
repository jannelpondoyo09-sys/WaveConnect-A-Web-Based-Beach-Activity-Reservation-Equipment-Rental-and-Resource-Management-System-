import { Mail, MapPin, Waves } from 'lucide-react'
import type { ReactNode } from 'react'
import { Outlet } from 'react-router-dom'
import { Navbar } from '../components/Navbar'

export function PublicLayout({ children }: { children?: ReactNode } = {}) {
  return (
    <div className="public-shell">
      <Navbar />
      <main className="public-main">
        {children ?? <Outlet />}
      </main>
      <footer className="site-footer">
        <svg aria-hidden="true" className="footer-wave" preserveAspectRatio="none" viewBox="0 0 1440 96">
          <path d="M0 64C180 18 326 23 493 53c181 33 310 43 475 2 154-39 299-54 472-9v50H0z" />
        </svg>
        <div className="footer-inner">
          <div className="footer-brand">
            <span className="brand-mark"><Waves aria-hidden="true" size={20} /></span>
            <div>
              <strong>WaveConnect</strong>
              <p>Make room for a little more ocean.</p>
            </div>
          </div>
          <div className="footer-contact">
            <span><MapPin aria-hidden="true" size={17} /> Dahican, Mati City, Davao Oriental</span>
            <a href="mailto:hello@waveconnect.test"><Mail aria-hidden="true" size={17} /> hello@waveconnect.test</a>
          </div>
          <p className="footer-note">
            Contact: hello@waveconnect.test
          </p>
        </div>
      </footer>
    </div>
  )
}
