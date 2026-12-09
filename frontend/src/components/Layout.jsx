import React, { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import Header from './Header'
import Footer from './Footer'

const Layout = () => {
  const location = useLocation()

  useEffect(() => {
    window.scrollTo({ top: 0, left: 0, behavior: 'instant' })
  }, [location.pathname])

  
  useEffect(() => {
    const observer = new IntersectionObserver(
      (entries, obs) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('revealed')
            obs.unobserve(entry.target)
          }
        })
      },
      {
        rootMargin: '0px 0px -30px 0px',
        threshold: 0.05,
      }
    )

    const scanAndObserve = () => {
      const elements = document.querySelectorAll(
        'main section, main .scroll-reveal, main [data-reveal], main .space-y-12 > div, main .space-y-10 > div'
      )
      elements.forEach((el) => {
        if (!el.classList.contains('revealed') && !el.classList.contains('scroll-reveal')) {
          el.classList.add('scroll-reveal')
          observer.observe(el)
        }
      })
    }

    const timer1 = setTimeout(scanAndObserve, 40)
    const timer2 = setTimeout(scanAndObserve, 350)

    const mutationObserver = new MutationObserver(() => {
      scanAndObserve()
    })

    const mainEl = document.querySelector('main')
    if (mainEl) {
      mutationObserver.observe(mainEl, { childList: true, subtree: true })
    }

    return () => {
      clearTimeout(timer1)
      clearTimeout(timer2)
      observer.disconnect()
      mutationObserver.disconnect()
    }
  }, [location.pathname])

  return (
    <div className="flex flex-col min-h-screen bg-background text-on-surface">
      <Header />
      <main className="flex-grow">
        <div key={location.pathname} className="animate-page-fade-in">
          <Outlet />
        </div>
      </main>
      <Footer />
    </div>
  )
}

export default Layout
